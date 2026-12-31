<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Jobs;

use App\Helpers\ExtensionHelper;
use App\Helpers\NotificationHelper;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** The server in the panel gets the new owner, too. Bloxent Bridge does that by itself; this is for the panel extension of Paymenter. */
class Owner implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public Service $service) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(): void
    {
        $server = $this->service->product?->server;
        if ($server?->extension === 'BloxentBridge') {
            return;
        }
        if ($server?->extension !== 'Pterodactyl') {
            $this->byHand('This kind of server has no owner that can be changed from here. If the customer before has a password for it, change it.');

            return;
        }
        $panel = ExtensionHelper::getExtension('server', $server->extension, $server->settings);
        $is = $panel->request('/api/application/servers/external/'.$this->service->id)['attributes'];
        $user = $this->service->user;
        $known = $panel->request('/api/application/users', 'get', ['filter' => ['email' => $user->email]])['data'] ?? [];
        // The panel looks for parts of an address. Only the very same one is the same person.
        $one = collect($known)->pluck('attributes')->first(fn (array $one): bool => strcasecmp($one['email'], $user->email) === 0)
            ?? $panel->request('/api/application/users', 'post', ['email' => $user->email, 'username' => substr(preg_replace('/[^a-z0-9]/', '', strtolower($user->first_name ?: 'user')) ?: 'user', 0, 20).'_'.$user->id, 'first_name' => $user->first_name ?: 'User', 'last_name' => $user->last_name ?: 'User'])['attributes'];
        $panel->request("/api/application/servers/{$is['id']}/details", 'patch', ['name' => $is['name'], 'user' => $one['id'], 'external_id' => $is['external_id'], 'description' => $is['description'] ?? '']);
    }

    public function failed(?Throwable $e): void
    {
        $this->byHand('The panel did not answer as expected: '.($e?->getMessage() ?? 'no reason'));
    }

    private function byHand(string $why): void
    {
        NotificationHelper::sendSystemEmailNotification('A server needs its new owner', '<p>Service #{{ $id }} ({{ $what }}) belongs to {{ $to }} now, in the shop. {{ $why }}</p>', data: ['id' => $this->service->id, 'what' => $this->service->product?->name, 'to' => $this->service->user?->email, 'why' => $why]);
    }
}
