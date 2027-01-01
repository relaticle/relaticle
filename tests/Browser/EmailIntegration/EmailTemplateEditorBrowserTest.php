<?php

declare(strict_types=1);

use App\Models\User;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\EmailIntegration\Http\Controllers\EmailPageController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

mutates(EmailPageController::class);

function openNewTemplate(int $width, int $height): AwaitableWebpage
{
    test()->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
    ]));

    return visitAs($user, "/app/{$workspace->slug}/email?tab=templates", $width, $height)
        ->click(byRole('button', 'New template').' >> nth=0')
        ->assertVisible(inRole('dialog', 'New template', byRole('toolbar', 'Text formatting')));
}

it('keeps every tool of the template body inside a phone screen', function (): void {
    $reached = "(() => {
        const toolbar = document.querySelector('[role=dialog] [role=toolbar][aria-label=\"Text formatting\"]');
        const isReached = (tool) => { tool.scrollIntoView({ inline: 'nearest', block: 'nearest', behavior: 'instant' }); const { left, right } = tool.getBoundingClientRect(); return left >= 0 && right <= innerWidth; };
        const tools = [...toolbar.querySelectorAll('button')];

        return [tools.length > 10, tools.filter((tool) => !isReached(tool)).map((tool) => tool.getAttribute('aria-label')), document.documentElement.scrollWidth <= innerWidth];
    })()";

    openNewTemplate(440, 956)
        ->assertScript($reached, [true, [], true])
        ->assertNoJavaScriptErrors();
});

it('starts the variables of a template closed and opens them from the toolbar', function (): void {
    $variables = byRole('menu', 'Insert variable');

    openNewTemplate(393, 852)
        ->assertMissing($variables)
        ->click(inRole('dialog', 'New template', byRole('button', 'Insert variable')))
        ->assertVisible($variables)
        ->assertNoJavaScriptErrors();
});
