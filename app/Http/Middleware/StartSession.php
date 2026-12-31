<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Middleware\StartSession as BaseStartSession;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use SessionHandlerInterface;

/**
 * The framework writes the whole session after every request. A request that ran beside another one then puts its old copy
 * back, and the message or the errors the other one left for the next page are gone. This one writes only what changed.
 */
final class StartSession extends BaseStartSession
{
    private const string LOADED = 'session.loaded';

    protected function startSession(Request $request, $session)
    {
        $started = parent::startSession($request, $session);

        $request->attributes->set(self::LOADED, $started->all());

        return $started;
    }

    protected function storeCurrentUrl(Request $request, $session): void
    {
        if (! $request->expectsJson()) {
            parent::storeCurrentUrl($request, $session);
        }
    }

    protected function saveSession($request): void
    {
        $session = $this->manager->driver();

        if ($session instanceof Store && $this->isUnchanged($request, $session) && $this->isKeptAlive($session)) {
            return;
        }

        parent::saveSession($request);
    }

    private function isUnchanged(Request $request, Store $session): bool
    {
        // A page React reads ahead leaves the waiting messages for the visit itself.
        if ($request->prefetch() && $request->inertia()) {
            return true;
        }

        $isMessageWaiting = $session->get('_flash.new', []) !== [] || $session->get('_flash.old', []) !== [];

        return $session->all() === $request->attributes->get(self::LOADED) && ($request->expectsJson() || ! $isMessageWaiting);
    }

    private function isKeptAlive(Store $session): bool
    {
        $handler = $session->getHandler();
        $lifetime = $this->getSessionLifetimeInSeconds();
        $now = now()->getTimestamp();

        return match (true) {
            $handler instanceof DatabaseSessionHandler => DB::connection(config('session.connection'))
                ->table(config('session.table'))
                ->where('id', $session->getId())
                ->where('last_activity', '>=', $now - $lifetime)
                ->update(['last_activity' => $now]) === 1,
            $handler instanceof CacheBasedSessionHandler => $handler->getCache()->touch($session->getId(), $lifetime),
            default => $this->rewrite($handler, $session->getId()),
        };
    }

    private function rewrite(SessionHandlerInterface $handler, string $id): bool
    {
        $stored = $handler->read($id);

        return is_string($stored) && $stored !== '' && $handler->write($id, $stored);
    }
}
