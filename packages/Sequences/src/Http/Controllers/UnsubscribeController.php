<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Http\Response;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Queries\DeliveryQuery;

final readonly class UnsubscribeController
{
    public function show(string $token, DeliveryQuery $delivery): Response
    {
        [$workspace, $address] = $this->resolve($token);
        if (! $workspace instanceof Workspace) {
            return $this->page(404);
        }

        $suppression = array_first($delivery->suppressed($workspace->id, [$address]));

        return $this->page(200, $workspace, $address, $suppression?->reason === SequenceSuppression::UNSUBSCRIBED);
    }

    public function store(string $token, SuppressAddress $suppress): Response
    {
        [$workspace, $address] = $this->resolve($token);
        if (! $workspace instanceof Workspace) {
            return $this->page(404);
        }
        $suppress->execute($workspace, $address, SequenceSuppression::UNSUBSCRIBED, 'link:'.hash('sha256', $token));

        return $this->page(200, $workspace, $address, true);
    }

    /** @return array{?Workspace, string} */
    private function resolve(string $token): array
    {
        $claim = UnsubscribeLink::read($token);

        return [$claim === null ? null : Workspace::query()->find($claim['workspace_id']), $claim['address'] ?? ''];
    }

    private function page(int $status, ?Workspace $workspace = null, string $address = '', bool $done = false): Response
    {
        return response()->view('sequences::unsubscribe', ['workspace' => $workspace?->name, 'address' => $address, 'done' => $done], $status);
    }
}
