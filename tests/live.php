<?php
// tests/live.php <egg> <node>: servers by the hour, and services that change hands, with a real panel. Makes, stops and deletes real test servers. The side of the shop is rolled back. Started by tests/live.sh.
chdir('/app');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Helpers\ExtensionHelper;
use App\Models\{Category, Order, Product, Server, Service, User};
use Illuminate\Support\Facades\{Cache, DB, Mail, Route, Schema};
use Illuminate\Support\{Carbon, Str};
use Paymenter\Extensions\Others\BloxentQuotes\{Hands, Hours};
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rate;

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void { global $good, $bad; if ($want === $got) { $good++; return; } $bad++; echo "WRONG  $what: wanted ".json_encode($want).', got '.Str::limit(json_encode($got), 500)."\n"; }
[$egg, $node] = [(int) $argv[1], (int) $argv[2]];
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction(); $clear = [];
try {
    Mail::fake(); Cache::setDefaultDriver('array'); config(['queue.default' => 'sync', 'settings.credits_enabled' => true, 'settings.mail_must_verify' => false]); Route::getRoutes()->refreshNameLookups(); Schema::hasTable('ext_bxidentity_checks') && DB::table('ext_bxidentity_checks')->update(['on' => false]);
    $cur = App\Models\Currency::first()->code; $cat = Category::create(['name' => 'Q', 'slug' => 'q-'.Str::random(6)]);
    $person = fn (string $n) => tap(User::withoutEvents(fn () => User::create(['first_name' => $n, 'last_name' => 'Lang', 'email' => strtolower(Str::random(12)).'@example.com', 'password' => 'x'])), fn ($u) => $u->forceFill(['email_verified_at' => now()])->saveQuietly())->fresh();
    $product = function (Server $row, array $set) use ($cat, $cur): Product { $p = Product::create(['name' => 'Box', 'slug' => 'b-'.Str::random(8), 'category_id' => $cat->id, 'server_id' => $row->id]); foreach ($set as $k => $v) $p->settings()->create(['key' => $k, 'value' => is_array($v) ? json_encode($v) : $v, 'type' => is_array($v) ? 'array' : 'string']); $p->plans()->create(['name' => 'M', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month'])->prices()->create(['price' => 7.3, 'currency_code' => $cur]); return $p->fresh(); };
    $size = ['memory' => 128, 'swap' => 0, 'disk' => 256, 'io' => 500, 'cpu' => 50, 'databases' => 0, 'backups' => 0];

    foreach (isset($argv[3]) ? [$argv[3]] : ['Pterodactyl', 'BloxentBridge'] as $kind) {
        if (! $row = $kind === 'BloxentBridge' && class_exists(Paymenter\Extensions\Servers\BloxentBridge\Line::class) ? Server::find((Paymenter\Extensions\Servers\BloxentBridge\Line::all()[0] ?? null)?->id) : Server::where('extension', $kind)->first()) { echo "no $kind here\n"; continue; }
        [$ana, $bob] = [$person('Ana'), $person('Bob')]; $ana->credits()->create(['currency_code' => $cur, 'amount' => 3]); $app->forgetInstance($kind);
        $p = $product($row, $size + ($kind === 'Pterodactyl' ? ['location_ids' => ['1'], 'node' => $node, 'egg_id' => $egg, 'additional_allocations' => 0, 'skip_scripts' => 1] : ['eggs' => [$egg], 'nodes' => [$node], 'ports' => 0])); $rate = Rate::create(['product_id' => $p->id, 'plan_id' => $p->plans->first()->id, 'more' => 0, 'cap' => true, 'least' => 24, 'idle' => 0, 'keep' => 7, 'most' => 0, 'on' => true])->fresh();
        if ($kind === 'Pterodactyl') {
            $panel = ExtensionHelper::getExtension('server', $kind, $row->settings);
            $there = function (Service $s) use ($panel): array { try { $x = $panel->request("/api/application/servers/external/$s->id", 'get', ['include' => 'user'])['attributes']; return ['suspended' => $x['suspended'], 'who' => $x['relationships']['user']['attributes']['email']]; } catch (Throwable $e) { str_contains($e->getMessage(), '404') || print('  '.Str::limit($e->getMessage(), 300)."\n"); return ['gone']; } }; $push = fn (Service $s) => null; $settle = fn (Service $s) => null;
        } else {
            $line = Paymenter\Extensions\Servers\BloxentBridge\Line::all()[0]; $keeper = Paymenter\Extensions\Servers\BloxentBridge\Keeper::class; $link = fn (Service $s) => Paymenter\Extensions\Servers\BloxentBridge\Models\Link::of($s)->refresh();
            $push = fn (Service $s) => $keeper::step($link($s)); $there = function (Service $s) use ($line, $link, $ana, $bob): array { $x = $line->ask('look', ['services' => [$s->id]])['servers'][$s->id]['state']; if ($x === 'gone') return ['gone']; foreach ([$ana, $bob] as $u) if (($line->ask('enter', ['person' => Paymenter\Extensions\Servers\BloxentBridge\Line::person($u), 'service' => $s->id])['why'] ?? null) === null) $who = $u->email; return ['suspended' => $x === 'paused', 'who' => $who ?? null]; };
            $settle = function (Service $s) use ($keeper, $line, $link): void { for ($i = 0; $i < 45 && ! $link($s)->settled; $i++) { sleep(1); $keeper::look($line, collect([$link($s)])); } };
        }
        $ends = function (Service $s) use ($kind, &$line, $there, $row): void { for ($i = 0; $i < 40; $i++) { try { $kind === 'Pterodactyl' ? ExtensionHelper::terminateServer($s) : $line->ask('end', ['service' => $s->id], 40); } catch (Throwable $e) { if (! str_contains((string) ($e->word ?? ''), 'busy')) return; } if ($there($s) === ['gone']) return; sleep(1); } echo "LEFT $s->id\n"; };

        $m = Hours::start($ana, $rate, $cur, $kind === 'Pterodactyl' ? [] : ['server_name' => 'By the hour'], [], []); $s = $m->service->fresh(); $clear[] = fn () => $ends($s); $push($s); $settle($s);
        is("$kind: made", ['suspended' => false, 'who' => $ana->email], $there($s)); Hours::rest($m->fresh()); $push($s); is("$kind: switched off", true, $there($s)['suspended'] ?? null); Hours::wake($m->fresh()); $push($s); is("$kind: on again", false, $there($s)['suspended'] ?? null);
        $bill = Hours::monthly($m->fresh()); ExtensionHelper::addPayment($bill->id, null, amount: $bill->remaining); $s->refresh(); is("$kind: by the month now", ['done', 'active', true], [$m->fresh()->state, $s->status, $s->expires_at !== null]);
        Hands::byTeam($s, $bob); $push($s); is("$kind: a new owner", ['suspended' => false, 'who' => $bob->email], $there($s));

        // Without credit for too long.
        $m = Hours::start($ana, $rate, $cur, $kind === 'Pterodactyl' ? [] : ['server_name' => 'Gone soon'], [], []); $s2 = $m->service->fresh(); $clear[] = fn () => $ends($s2); $push($s2); $settle($s2); $ana->credits()->first()->update(['amount' => 0]); $real = now(); Carbon::setTestNow($real->copy()->addMinutes(5)); Hours::run(); $push($s2); is("$kind: empty", ['empty', true], [$m->fresh()->state, $there($s2)['suspended'] ?? null]);
        Carbon::setTestNow($real->copy()->addDays(8)); Hours::run(); Carbon::setTestNow(); is("$kind: over", ['done', 'cancelled'], [$m->fresh()->state, $s2->fresh()->status]); $kind === 'BloxentBridge' && $keeper::now($link($s2)); is("$kind: deleted", ['gone'], $there($s2));
    }
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 1200)."\n";
} finally {
    Carbon::setTestNow(); foreach ($clear as $one) try { $one(); } catch (Throwable $e) { echo 'LEFT '.$e->getMessage()."\n"; }
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);
