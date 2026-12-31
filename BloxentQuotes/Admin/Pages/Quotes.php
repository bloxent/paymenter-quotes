<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Admin\Pages;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Width;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentQuotes\Contracts;
use Paymenter\Extensions\Others\BloxentQuotes\Hands;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Contract;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Hand;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Line;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Meter;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Quote;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rate;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rule;
use Paymenter\Extensions\Others\BloxentQuotes\Offers;
use Paymenter\Extensions\Others\BloxentQuotes\Paper;
use Paymenter\Extensions\Others\BloxentQuotes\Refused;

/** Prices in writing, contracts, prices by the hour, and services that change hands. */
class Quotes extends Page
{
    public const array TABS = ['quotes' => 'Quotes', 'contracts' => 'Contracts', 'hours' => 'By the hour', 'hands' => 'Handed over'];

    /** Ready terms, so nobody starts with an empty page. */
    public const array READY = [
        'year' => ['12 months for less', ['months' => 12, 'notice' => 30, 'after' => 'open', 'less' => 10, 'how' => 'offer']],
        'half' => ['6 months for less', ['months' => 6, 'notice' => 30, 'after' => 'open', 'less' => 5, 'how' => 'offer']],
        'root' => ['At least 3 months', ['months' => 3, 'notice' => 30, 'after' => 'open', 'less' => 0, 'how' => 'must']],
        'event' => ['One month, then it ends', ['months' => 1, 'notice' => 0, 'after' => 'end', 'less' => 0, 'how' => 'must']],
    ];

    protected string $view = 'bxquotes::admin';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-draft-line';

    protected static ?string $title = 'Quotes';

    protected static ?string $slug = 'bloxent-quotes';

    #[Url]
    public string $tab = 'quotes';

    #[Url]
    public ?int $one = null;

    #[Url]
    public string $search = '';

    #[Url]
    public string $state = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxquotes.view');
    }

    public static function getNavigationBadge(): ?string
    {
        return ($many = Quote::where('state', 'asked')->count()) ? (string) $many : null;
    }

    private static function may(string $what): bool
    {
        return (bool) auth()->user()?->hasPermission("admin.bxquotes.$what");
    }

    /** Does something, and says what was in the way. */
    private function run(string $done, Closure $do): void
    {
        try {
            $do();
            Notification::make()->title($done)->success()->send();
        } catch (Refused $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }

    private static function people(string $search): array
    {
        return User::where(fn ($all) => $all->where('email', 'like', "%$search%")->orWhereRaw("concat(coalesce(first_name, ''), ' ', coalesce(last_name, '')) like ?", ["%$search%"]))->limit(20)->get()->mapWithKeys(fn (User $one): array => [$one->id => "$one->name ($one->email)"])->all();
    }

    private static function person(int|string|null $value): ?string
    {
        return ($user = User::find($value)) ? "$user->name ($user->email)" : null;
    }

    /** @return array<int, string> */
    private static function plans(?int $product, bool $month = false): array
    {
        $all = Plan::where(['priceable_type' => Product::class, 'priceable_id' => $product])->get();

        return $all->when($month, fn ($all) => $all->filter(fn (Plan $one): bool => $one->type === 'recurring' && $one->billing_unit === 'month' && (int) $one->billing_period === 1))->mapWithKeys(fn (Plan $one): array => [$one->id => $one->name ?: ($one->type === 'recurring' ? "Every $one->billing_period $one->billing_unit" : Str::headline($one->type))])->all();
    }

    private static function shape(array $choices, ?Product $product): array
    {
        $all = [];
        foreach ($product?->configOptions ?? [] as $option) {
            $value = $choices[$option->id] ?? null;
            $words = in_array($option->type, ['text', 'number'], true);
            if ($option->type === 'checkbox') {
                $value = $value ? $option->children->first()?->id : null;
            }
            if ($value === null || $value === '' || (! $words && ! $option->children->contains('id', (int) $value))) {
                continue;
            }
            $all[] = ['option_id' => $option->id, 'option_name' => $option->name, 'option_type' => $option->type, 'option_env_variable' => $option->env_variable, 'value' => $words ? $value : (int) $value, 'value_name' => $words ? (string) $value : ($option->type === 'checkbox' ? 'Yes' : $option->children->firstWhere('id', (int) $value)->name)];
        }

        return $all;
    }

    /** What the shop takes itself, put into the line as a start. */
    private static function suggest(callable $get, callable $set): void
    {
        $product = Product::with('configOptions.children')->find($get('product_id'));
        $plan = Plan::find($get('plan_id'));
        if ($product && $plan && ($is = Offers::normal($product, $plan, self::shape((array) $get('choices'), $product), (string) $get('../../currency_code')))) {
            $set('price', $is[0]);
            $set('setup', $is[1]);
            $set('normal', $is[0]);
        }
    }

    public function writeAction(): Action
    {
        return Action::make('write')->label(fn (array $arguments): string => isset($arguments['id']) ? 'Change it' : 'Write a quote')->color(fn (array $arguments): string => isset($arguments['id']) ? 'gray' : 'primary')->modalWidth(Width::FourExtraLarge)->modalHeading(fn (array $arguments): string => isset($arguments['id']) ? 'Change the quote' : 'Write a quote')->modalSubmitActionLabel('Save')->authorize(fn (): bool => self::may('write'))
            ->fillForm(function (array $arguments): array {
                $quote = isset($arguments['id']) ? Quote::with('lines')->findOrFail($arguments['id']) : null;

                return $quote ? $quote->only(['user_id', 'name', 'email', 'company', 'currency_code', 'title', 'text', 'foot', 'note', 'rule_id', 'pay_days']) + ['until' => $quote->until?->toDateString(), 'known' => $quote->user_id !== null || ! $quote->email, 'lines' => $quote->lines->map(fn (Line $one): array => $one->only(['id', 'product_id', 'plan_id', 'name', 'text', 'quantity', 'price', 'setup', 'normal', 'optional']) + ['choices' => collect($one->options)->mapWithKeys(fn ($set): array => [$set['option_id'] => $set['option_type'] === 'checkbox' ? filled($set['value'] ?? null) && ($set['value_name'] ?? '') !== 'No' : ($set['value'] ?? null)])->all()])->all()]
                    : ['known' => true, 'user_id' => $arguments['user'] ?? null, 'currency_code' => config('settings.default_currency'), 'until' => today()->addDays(Offers::$set['days'])->toDateString(), 'pay_days' => 14, 'lines' => [['quantity' => 1, 'setup' => 0]]];
            })
            ->schema([
                Toggle::make('known')->label('The customer has an account')->live(),
                Select::make('user_id')->label('For')->searchable()->visible(fn (callable $get): bool => (bool) $get('known'))->required(fn (callable $get): bool => (bool) $get('known'))->getSearchResultsUsing(self::people(...))->getOptionLabelUsing(self::person(...)),
                Grid::make(2)->visible(fn (callable $get): bool => ! $get('known'))->schema([
                    TextInput::make('name')->label('Name')->required()->maxLength(190),
                    TextInput::make('email')->label('E-mail')->email()->required()->maxLength(190)->helperText('They open the quote with the link, and make an account when they say yes.'),
                ]),
                Grid::make(2)->schema([
                    TextInput::make('company')->label('Company')->maxLength(160),
                    Select::make('currency_code')->label('Currency')->required()->live()->native(false)->options(fn (): array => Currency::pluck('code', 'code')->all()),
                ]),
                TextInput::make('title')->label('Title')->maxLength(160)->placeholder('Three servers for the spring season'),
                Textarea::make('text')->label('Before the prices')->rows(3)->maxLength(6000),
                Repeater::make('lines')->label('What is in it')->minItems(1)->maxItems(50)->reorderable()->collapsible()->itemLabel(fn (array $state): ?string => $state['name'] ?? null)->addActionLabel('One more')->schema([
                    Hidden::make('id'), Hidden::make('normal'),
                    Grid::make(2)->schema([
                        Select::make('product_id')->label('Product')->searchable()->native(false)->placeholder('None: work that is paid once')->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all())->live()
                            ->afterStateUpdated(function (callable $get, callable $set, $state): void {
                                $set('name', Product::find($state)?->name);
                                $set('plan_id', array_key_first(self::plans($state ? (int) $state : null)));
                                $set('choices', []);
                                $set('normal', null);
                                self::suggest($get, $set);
                            }),
                        Select::make('plan_id')->label('Plan')->native(false)->live()->visible(fn (callable $get): bool => (bool) $get('product_id'))->required(fn (callable $get): bool => (bool) $get('product_id'))->options(fn (callable $get): array => self::plans((int) $get('product_id')))->afterStateUpdated(self::suggest(...)),
                    ]),
                    Grid::make(2)->statePath('choices')->visible(fn (callable $get): bool => (bool) $get('product_id'))->schema(fn (callable $get): array => ($product = Product::with('configOptions.children')->find($get('product_id'))) ? $product->configOptions->map(fn ($one) => match (true) {
                        $one->type === 'checkbox' => Checkbox::make((string) $one->id)->label($one->name)->live()->afterStateUpdated(fn (callable $get, callable $set) => self::suggest(fn (string $key) => $get('../'.$key), fn (string $key, $value) => $set('../'.$key, $value))),
                        in_array($one->type, ['text', 'number'], true) => TextInput::make((string) $one->id)->label($one->name)->maxLength(190),
                        default => Select::make((string) $one->id)->label($one->name)->native(false)->live()->options($one->children->pluck('name', 'id')->all())->afterStateUpdated(fn (callable $get, callable $set) => self::suggest(fn (string $key) => $get('../'.$key), fn (string $key, $value) => $set('../'.$key, $value))),
                    })->all() : []),
                    Grid::make(4)->schema([
                        TextInput::make('name')->label('Name')->required()->maxLength(160)->columnSpan(3),
                        TextInput::make('quantity')->label('Number')->numeric()->integer()->required()->minValue(1)->maxValue(500)->default(1),
                        TextInput::make('price')->label(fn (callable $get): string => $get('product_id') ? 'Price for each period' : 'Price')->numeric()->required()->minValue(0)->maxValue(99999999)->columnSpan(2)->helperText(fn (callable $get): ?string => $get('normal') !== null ? 'In the shop: '.number_format((float) $get('normal'), 2) : null),
                        TextInput::make('setup')->label('Once at the start')->numeric()->minValue(0)->maxValue(99999999)->default(0)->columnSpan(2),
                    ]),
                    Textarea::make('text')->label('Words to it')->rows(2)->maxLength(2000),
                    Toggle::make('optional')->label('The customer can leave it out'),
                ]),
                Select::make('rule_id')->label('Contract')->native(false)->placeholder('What the products ask for')->options(fn (): array => Rule::orderBy('name')->pluck('name', 'id')->all())->helperText('Counts for everything in the quote that comes again. The price is the one written above.'),
                Textarea::make('foot')->label('After the prices')->rows(2)->maxLength(4000),
                Grid::make(2)->schema([
                    DatePicker::make('until')->label('Good until')->native(false)->minDate(today())->required(),
                    TextInput::make('pay_days')->label('Days to pay the bill')->numeric()->integer()->required()->minValue(0)->maxValue(120),
                ]),
                Textarea::make('note')->label('Only for the team')->rows(2)->maxLength(4000),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless(self::may('write'), 403);
                $this->run('Saved. It is not sent yet.', function () use ($data, $arguments): void {
                    $this->one = DB::transaction(function () use ($data, $arguments): int {
                        $quote = isset($arguments['id']) ? Quote::whereKey($arguments['id'])->lockForUpdate()->firstOrFail() : new Quote(['token' => Str::random(48)]);
                        if ($quote->exists && in_array($quote->state, ['accepted', 'back'], true)) {
                            throw new Refused('not_open');
                        }
                        $known = (bool) ($data['known'] ?? false);
                        $quote->fill(array_intersect_key($data, array_flip(['company', 'currency_code', 'title', 'text', 'foot', 'note', 'rule_id', 'until', 'pay_days'])) + ['user_id' => $known ? $data['user_id'] : null, 'name' => $known ? null : $data['name'], 'email' => $known ? null : $data['email'], 'state' => 'draft'])->save();
                        $keep = [];
                        foreach (array_values($data['lines']) as $sort => $one) {
                            $product = ($one['product_id'] ?? null) ? Product::with('configOptions.children')->findOrFail($one['product_id']) : null;
                            $plan = $product ? Plan::where(['priceable_type' => Product::class, 'priceable_id' => $product->id])->findOrFail($one['plan_id'] ?? 0) : null;
                            $options = self::shape((array) ($one['choices'] ?? []), $product);
                            $line = ($one['id'] ?? null) ? $quote->lines()->findOrFail($one['id']) : new Line(['quote_id' => $quote->id]);
                            if ($line->exists && $line->product_id !== $product?->id) {
                                $line->answers = null;
                            }
                            $line->fill(['sort' => $sort, 'product_id' => $product?->id, 'plan_id' => $plan?->id, 'name' => $one['name'], 'text' => $one['text'] ?? null, 'options' => $options ?: null, 'quantity' => $one['quantity'], 'price' => round((float) $one['price'], 2), 'setup' => round((float) ($one['setup'] ?? 0), 2), 'normal' => $product ? (Offers::normal($product, $plan, $options, $data['currency_code'])[0] ?? null) : null, 'optional' => (bool) ($one['optional'] ?? false)])->save();
                            $keep[] = $line->id;
                        }
                        $quote->lines()->whereNotIn('id', $keep)->delete();

                        return $quote->id;
                    });
                    $this->tab = 'quotes';
                });
            });
    }

    public function sendAction(): Action
    {
        return Action::make('send')->label(fn (array $arguments): string => Quote::whereKey($arguments['id'] ?? 0)->value('sent_at') ? 'Send again' : 'Send')->authorize(fn (): bool => self::may('write'))->requiresConfirmation()->modalHeading('Send the quote')->modalDescription(fn (array $arguments): string => 'It goes to '.(($quote = Quote::with('user')->find($arguments['id'] ?? 0)) ? ($quote->user?->email ?? $quote->email) : '').'.')
            ->action(fn (array $arguments) => $this->run('Sent', fn () => Offers::send(Quote::findOrFail($arguments['id'] ?? 0))));
    }

    public function answerAction(): Action
    {
        return Action::make('answer')->label('Write to them')->color('gray')->authorize(fn (): bool => self::may('write'))->modalSubmitActionLabel('Send')->schema([Textarea::make('text')->label('Your words')->required()->rows(5)->maxLength(4000)])
            ->action(fn (array $data, array $arguments) => $this->run('Sent', function () use ($data, $arguments): void {
                $quote = Quote::findOrFail($arguments['id'] ?? 0);
                // Without a page they can open, a letter would lead nowhere.
                in_array($quote->state, ['sent', 'accepted', 'declined', 'old'], true) || throw new Refused('not_open');
                Offers::write($quote, auth()->user(), $data['text'], true);
            }));
    }

    public function copyAction(): Action
    {
        return Action::make('copy')->label('Copy')->color('gray')->authorize(fn (): bool => self::may('write'))->action(fn (array $arguments) => $this->run('Copied', function () use ($arguments): void {
            $this->one = Offers::copy(Quote::findOrFail($arguments['id'] ?? 0))->id;
        }));
    }

    public function backAction(): Action
    {
        return Action::make('back')->label('Take it back')->color('danger')->link()->authorize(fn (): bool => self::may('write'))->requiresConfirmation()->modalDescription('The link stops working. Nobody gets a letter about it.')
            ->action(fn (array $arguments) => $this->run('Taken back', fn () => Offers::back(Quote::findOrFail($arguments['id'] ?? 0))));
    }

    public function paperAction(): Action
    {
        return Action::make('paper')->label('PDF')->color('gray')->action(function (array $arguments) {
            abort_unless(self::canAccess(), 403);
            $quote = Quote::findOrFail($arguments['id'] ?? 0);

            return response()->streamDownload(fn () => print (Paper::of($quote)->output()), preg_replace('/[^A-Za-z0-9-]/', '-', $quote->number ?: 'draft').'.pdf');
        });
    }

    /** They said yes on the phone, or on paper. */
    public function yesAction(): Action
    {
        return Action::make('yes')->label('They said yes')->color('gray')->authorize(fn (): bool => self::may('write'))->modalHeading('Write down that they said yes')->modalDescription('The order and the bill are made at once. It is written down that you did it.')
            ->schema(fn (array $arguments): array => [
                Select::make('user')->label('Account')->searchable()->required()->getSearchResultsUsing(self::people(...))->getOptionLabelUsing(self::person(...))->visible(! Quote::whereKey($arguments['id'] ?? 0)->value('user_id')),
                TextInput::make('name')->label('Who said yes')->required()->maxLength(120),
            ])
            ->action(fn (array $data, array $arguments) => $this->run('The order is there', function () use ($data, $arguments): void {
                $quote = Quote::with('lines.plan', 'lines.product', 'currency', 'rule', 'user')->findOrFail($arguments['id'] ?? 0);
                $user = $quote->user ?? User::findOrFail($data['user'] ?? 0);
                if (collect(Offers::asks($quote))->flatten(1)->contains(fn (array $one): bool => (bool) ($one['required'] ?? false))) {
                    throw new Refused('asks_first');
                }
                Offers::accept($quote, $user, $data['name'], Offers::mark($quote, $user), $quote->lines->where('optional', true)->where('taken', true)->modelKeys(), team: auth()->user());
            }));
    }

    public function ruleAction(): Action
    {
        return Action::make('rule')->label(fn (array $arguments): string => isset($arguments['id']) ? 'Change' : 'New')->size('sm')->color('gray')->modalHeading('Contract')->modalWidth(Width::TwoExtraLarge)->modalSubmitActionLabel('Save')->authorize(fn (): bool => self::may('update'))
            ->fillForm(fn (array $arguments): array => isset($arguments['id']) ? Rule::findOrFail($arguments['id'])->attributesToArray() : ['name' => self::READY[$arguments['ready'] ?? ''][0] ?? '', 'on' => true, 'again' => 1, 'products' => []] + (self::READY[$arguments['ready'] ?? ''][1] ?? ['months' => 12, 'notice' => 30, 'after' => 'open', 'less' => 0, 'how' => 'offer']))
            ->schema([
                TextInput::make('name')->label('Name')->required()->maxLength(80)->helperText('Customers read it.'),
                Select::make('how')->label('For whom')->native(false)->required()->live()->options(['offer' => 'Offered to those who have the service: longer for less', 'must' => 'Everybody who orders it agrees to it']),
                Select::make('products')->label('Products')->multiple()->searchable()->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all())->helperText('Empty: all of them.'),
                Grid::make(2)->schema([
                    TextInput::make('months')->label('At least')->numeric()->integer()->required()->minValue(1)->maxValue(60)->suffix('months'),
                    TextInput::make('notice')->label('Notice')->numeric()->integer()->required()->minValue(0)->maxValue(180)->suffix('days'),
                    Select::make('after')->label('Afterwards')->native(false)->required()->live()->options(Rule::AFTER),
                    TextInput::make('again')->label('Begins again for')->numeric()->integer()->minValue(1)->maxValue(24)->suffix('months')->visible(fn (callable $get): bool => $get('after') === 'again')->required(fn (callable $get): bool => $get('after') === 'again'),
                    TextInput::make('less')->label('Costs less')->numeric()->minValue(0)->maxValue(90)->suffix('%')->visible(fn (callable $get): bool => $get('how') === 'offer'),
                ]),
                Textarea::make('text')->label('More words to it')->rows(3)->maxLength(4000),
                Toggle::make('on')->label('Turned on'),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless(self::may('update'), 403);
                $data['less'] = $data['how'] === 'offer' ? (float) ($data['less'] ?? 0) : 0;
                $data['again'] = (int) ($data['again'] ?? 1) ?: 1;
                $data['products'] = array_values(array_map(intval(...), $data['products'] ?? [])) ?: null;
                isset($arguments['id']) ? Rule::findOrFail($arguments['id'])->update($data) : Rule::create($data);
                Notification::make()->title('Saved. Contracts that run stay as they were agreed.')->success()->send();
            });
    }

    public function dropRuleAction(): Action
    {
        return Action::make('dropRule')->label('Delete')->size('sm')->color('danger')->link()->authorize(fn (): bool => self::may('update'))->requiresConfirmation()->modalDescription('Contracts that run stay as they were agreed.')->action(function (array $arguments): void {
            Rule::findOrFail($arguments['id'] ?? 0)->delete();
            Notification::make()->title('Deleted')->success()->send();
        });
    }

    public function endAction(): Action
    {
        return Action::make('end')->label('End for them')->size('sm')->color('gray')->authorize(fn (): bool => self::may('update'))->requiresConfirmation()->modalHeading('Write down that they leave')->modalDescription(fn (array $arguments): string => ($is = Contract::with('service.plan')->find($arguments['id'] ?? 0)) && $is->ends_at && $is->service->expires_at ? 'It ends on '.Contracts::earliest($is)->format('j F Y').', as agreed. They get a letter.' : '')
            ->action(fn (array $arguments) => $this->run('Written down', function () use ($arguments): void {
                $is = Contract::with('user')->findOrFail($arguments['id'] ?? 0);
                Contracts::leave($is, $is->user);
            }));
    }

    public function freeAction(): Action
    {
        return Action::make('free')->label('Let them go')->size('sm')->color('danger')->link()->authorize(fn (): bool => self::may('update'))->requiresConfirmation()->modalDescription('The contract is gone at once, and the service can be cancelled like any other. The price stays as it is now.')
            ->action(fn (array $arguments) => $this->run('The contract is gone', fn () => Contracts::free(Contract::findOrFail($arguments['id'] ?? 0))));
    }

    public function rateAction(): Action
    {
        return Action::make('rate')->label(fn (array $arguments): string => isset($arguments['id']) ? 'Change' : 'Add a product')->size('sm')->color('gray')->modalHeading('By the hour')->modalWidth(Width::TwoExtraLarge)->modalSubmitActionLabel('Save')->authorize(fn (): bool => self::may('update'))
            ->fillForm(fn (array $arguments): array => isset($arguments['id']) ? Rate::findOrFail($arguments['id'])->attributesToArray() : ['more' => 20, 'cap' => true, 'least' => 24, 'idle' => 30, 'keep' => 7, 'most' => 3, 'on' => true])
            ->schema([
                Grid::make(2)->schema([
                    Select::make('product_id')->label('Product')->searchable()->required()->live()->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all())->afterStateUpdated(fn (callable $set, $state) => $set('plan_id', array_key_first(self::plans((int) $state, true)))),
                    Select::make('plan_id')->label('Plan')->native(false)->required()->options(fn (callable $get): array => self::plans((int) $get('product_id'), true))->helperText('Only a plan of one month. The price of the hour comes from it, with everything the customer chooses.'),
                    TextInput::make('more')->label('Dearer than the month')->numeric()->required()->minValue(0)->maxValue(500)->suffix('%')->helperText('A month has '.Rate::HOURS.' hours. With 20 % an hour costs a little more than its share.'),
                    TextInput::make('idle')->label('Switched off it costs')->numeric()->integer()->required()->minValue(0)->maxValue(100)->suffix('% of the hour'),
                    TextInput::make('least')->label('Credit to start with')->numeric()->integer()->required()->minValue(1)->maxValue(2000)->suffix('hours'),
                    TextInput::make('keep')->label('Kept without credit')->numeric()->integer()->required()->minValue(0)->maxValue(90)->suffix('days')->helperText('Then the server is deleted.'),
                    TextInput::make('most')->label('At most for each customer')->numeric()->integer()->required()->minValue(0)->maxValue(500)->helperText('0: as many as they like.'),
                ]),
                Toggle::make('cap')->label('Never more than the price of the month'),
                Toggle::make('on')->label('Turned on'),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless(self::may('update'), 403);
                abort_unless(isset(self::plans((int) $data['product_id'], true)[$data['plan_id']]), 422);
                isset($arguments['id']) ? Rate::findOrFail($arguments['id'])->update($data) : Rate::create($data);
                Notification::make()->title('Saved. Servers that run keep their price.')->success()->send();
            });
    }

    public function dropRateAction(): Action
    {
        return Action::make('dropRate')->label('Delete')->size('sm')->color('danger')->link()->authorize(fn (): bool => self::may('update'))->requiresConfirmation()->modalDescription('Servers that run go on, and are still counted.')->action(function (array $arguments): void {
            Rate::findOrFail($arguments['id'] ?? 0)->delete();
            Notification::make()->title('Deleted')->success()->send();
        });
    }

    public function handAction(): Action
    {
        return Action::make('hand')->label('Give a service to somebody')->authorize(fn (): bool => self::may('give'))->modalHeading('Give a service to another customer')->modalDescription('It moves at once, with its server, its paid days, its contract and its next bills. Bills of the past stay where they are.')->modalSubmitActionLabel('Move it')
            ->schema([
                Select::make('service')->label('Service')->searchable()->required()->getSearchResultsUsing(fn (string $search): array => Service::with('user', 'product')->where('status', 'active')->where(fn ($all) => $all->where('id', $search)->orWhereHas('user', fn ($user) => $user->where('email', 'like', "%$search%")))->limit(20)->get()->mapWithKeys(fn (Service $one): array => [$one->id => "#$one->id {$one->label}, {$one->user->email}"])->all())->getOptionLabelUsing(fn ($value): ?string => ($one = Service::find($value)) ? "#$one->id {$one->label}, {$one->user->email}" : null)->helperText('Its number, or the address of its owner.'),
                Select::make('user')->label('New owner')->searchable()->required()->getSearchResultsUsing(self::people(...))->getOptionLabelUsing(self::person(...)),
            ])
            ->action(function (array $data): void {
                abort_unless(self::may('give'), 403);
                $this->run('It has moved', fn () => Hands::byTeam(Service::findOrFail($data['service']), User::findOrFail($data['user'])));
            });
    }

    public function show(?int $id): void
    {
        $this->one = $id;
    }

    protected function getViewData(): array
    {
        abort_unless(self::canAccess(), 403);
        $tab = isset(self::TABS[$this->tab]) ? $this->tab : 'quotes';
        $find = trim($this->search);
        $who = fn ($user) => $user->where('email', 'like', "%$find%")->orWhereRaw("concat(coalesce(first_name, ''), ' ', coalesce(last_name, '')) like ?", ["%$find%"]);

        return ['on' => $tab, 'may' => ['write' => self::may('write'), 'update' => self::may('update'), 'give' => self::may('give')], 'many' => ['quotes' => Quote::where('state', 'asked')->count()]] + match ($tab) {
            'quotes' => $this->quotes($find, $who),
            'contracts' => ['rules' => Rule::orderBy('id')->get(), 'names' => Product::pluck('name', 'id'), 'runs' => Contract::selectRaw('rule_id, count(*) as many')->whereNotNull('starts_at')->groupBy('rule_id')->pluck('many', 'rule_id'),
                'rows' => Contract::with('service.product', 'service.currency', 'user')->whereNotNull('starts_at')->whereHas('service', fn ($all) => $all->where('status', '!=', 'cancelled'))->when($find !== '', fn ($all) => $all->whereHas('user', $who))->orderByRaw('leave_at is null')->orderBy('ends_at')->limit(100)->get()],
            'hours' => ['rates' => Rate::with('product', 'plan.prices')->orderBy('id')->get(), 'rows' => Meter::with('service.product', 'user', 'usage')->when($find !== '', fn ($all) => $all->whereHas('user', $who))->orderByRaw("state = 'done'")->latest('id')->limit(100)->get(),
                'taken' => DB::table('ext_bxquotes_usage as u')->join('ext_bxquotes_meters as m', 'm.id', '=', 'u.meter_id')->join('services as s', 's.id', '=', 'm.service_id')->where('u.month', now()->format('Y-m'))->groupBy('s.currency_code')->selectRaw('s.currency_code as code, sum(u.`sum`) as total')->pluck('total', 'code')],
            'hands' => ['rows' => Hand::with('service.product', 'from', 'to')->when($find !== '', fn ($all) => $all->where(fn ($all) => $all->whereHas('from', $who)->orWhereHas('to', $who)))->latest('id')->limit(100)->get()],
        };
    }

    private function quotes(string $find, Closure $who): array
    {
        $rows = Quote::with('user', 'lines.plan', 'currency')->when($this->state !== '', fn ($all) => $all->where('state', $this->state))->when($find !== '', fn ($all) => $all->where(fn ($all) => $all->where('number', 'like', "%$find%")->orWhere('title', 'like', "%$find%")->orWhere('company', 'like', "%$find%")->orWhere('email', 'like', "%$find%")->orWhere('name', 'like', "%$find%")->orWhereHas('user', $who)))->orderByRaw("state = 'asked' desc")->latest('id')->limit(100)->get();
        $quote = $this->one ? Quote::with('user', 'lines.plan', 'lines.product', 'currency', 'rule', 'words.user')->find($this->one) : null;
        $since = now()->subDays(90);
        [$yes, $no] = [Quote::where('state', 'accepted')->where('decided_at', '>=', $since)->count(), Quote::whereIn('state', ['declined', 'old'])->where('decided_at', '>=', $since)->count()];

        return ['rows' => $rows, 'quote' => $quote, 'sums' => $quote ? Offers::sums($quote, $quote->user) : null, 'terms' => $quote ? Offers::terms($quote) : collect(), 'numbers' => [
            'To write' => [Quote::where('state', 'asked')->count(), 'Somebody asked for them'], 'Sent' => [Quote::where('state', 'sent')->count(), Quote::where('state', 'sent')->whereNotNull('seen_at')->count().' of them opened'],
            'Accepted' => [$yes, 'In the last 90 days'], 'Out of 100' => [$yes + $no ? (int) round($yes / ($yes + $no) * 100) : 0, 'say yes, in the last 90 days'],
        ]];
    }
}
