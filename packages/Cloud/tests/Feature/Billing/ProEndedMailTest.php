<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\Plan;
use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Cloud\Billing\Filament\Billing;
use Relaticle\Cloud\Billing\Mail\ProEndedMail;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

mutates(ProEndedMail::class);

function proEndedWorkspace(array $attributes = []): Workspace
{
    return Workspace::factory()->create([
        'name' => 'Acme',
        'user_id' => User::factory()->create()->id,
        'plan' => Plan::Baseline,
        'pro_trial_used_at' => now()->subDay(),
        'trial_ends_at' => null,
        'hosted_free_grandfathered_at' => null,
        ...$attributes,
    ]);
}

it('tells the owner the trial ended, the workspace is paused, and how to reopen it', function (): void {
    $this->travelTo('2026-09-06 12:00:00');
    $workspace = proEndedWorkspace(['paused_at' => now()]);
    $billingUrl = Billing::getUrl(panel: 'app', tenant: $workspace);

    $mail = ProEndedMail::afterTrial($workspace);

    $mail->assertHasSubject('Your Pro trial for Acme has ended');
    $mail->assertSeeInHtml('Your Pro trial for Acme has ended');
    $mail->assertSeeInHtml('Your records are safe. Choose a plan, or extend the trial by 7 days.');
    $mail->assertSeeInHtml('Acme is paused. Your records are safe.');
    $mail->assertSeeInHtml('If no one signs in, we delete Acme on Nov 5, 2026. Choose a plan before then to keep it.');
    $mail->assertSeeInHtml(__('mail.trial_ending.keeps', ['credits' => number_format(Plan::Pro->credits())]));
    $mail->assertSeeInHtml('Choose a plan');
    $mail->assertSeeInHtml('Need more time?');
    $mail->assertSeeInHtml('Extend your trial by 7 days');
    $mail->assertSeeInHtml('from the billing page. You can do this once.');
    $mail->assertSeeInHtml($billingUrl);
    $mail->assertSeeInText('[Extend your trial by 7 days]('.$billingUrl.')');
    $mail->assertSeeInHtml('Questions? Reply to this email.');
    $mail->assertDontSeeInHtml(__('mail.pro_ended.restore'));
    $mail->assertDontSeeInHtml('mail.pro_ended.');

    expect($mail->envelope()->subject)->not->toStartWith('mail.');
});

it('dates the 60-day line from the pause in the owner timezone', function (): void {
    $workspace = proEndedWorkspace(['paused_at' => '2026-09-06 23:30:00']);
    $workspace->owner->forceFill(['timezone' => 'Pacific/Auckland'])->save();

    ProEndedMail::afterTrial($workspace->refresh())->assertSeeInHtml('on Nov 6, 2026. Choose a plan before then to keep it.');
});

it('states no 60-day rule when the workspace was never paused', function (): void {
    ProEndedMail::afterTrial(proEndedWorkspace())->assertDontSeeInHtml('60 days');
});

it('states no 60-day rule to a workspace that bought a credit pack or owes a managed invoice', function (Closure $arrange): void {
    $workspace = proEndedWorkspace(['paused_at' => now()]);
    $arrange($workspace);

    ProEndedMail::afterTrial($workspace)->assertDontSeeInHtml('60 days');
})->with([
    'credit pack' => fn (Workspace $workspace): Model => AiCreditTransaction::factory()->create(['workspace_id' => $workspace->getKey(), 'type' => AiCreditType::Purchase]),
    'managed invoice' => fn (Workspace $workspace): Model => $workspace->subscriptions()->create(['type' => 'managed_pending', 'stripe_id' => 'sub_managed', 'stripe_status' => 'incomplete', 'stripe_price' => 'price_pro_monthly_test', 'quantity' => 1]),
]);

it('keeps the date chosen when the mail was built, even if the pause date moves before it renders', function (): void {
    $workspace = proEndedWorkspace(['paused_at' => '2026-09-06 12:00:00']);
    $mail = ProEndedMail::afterTrial($workspace);

    $workspace->forceFill(['paused_at' => '2026-09-20 12:00:00'])->save();

    $mail->assertSeeInHtml('on Nov 5, 2026. Choose a plan before then to keep it.');
});

it('states the 60-day rule on an extended trial that ended', function (): void {
    $mail = ProEndedMail::afterTrial(proEndedWorkspace(['trial_extended_at' => now()->subWeek(), 'paused_at' => now()]));

    $mail->assertSeeInHtml('Choose a plan before then to keep it.');
});

it('states no 60-day rule for a grandfathered workspace, a subscription or a managed plan', function (): void {
    $grandfathered = proEndedWorkspace(['hosted_free_grandfathered_at' => now()->subYear()]);

    ProEndedMail::afterTrial($grandfathered)->assertDontSeeInHtml('60 days');
    ProEndedMail::afterSubscription(proEndedWorkspace())->assertDontSeeInHtml('60 days');
    ProEndedMail::afterManagedPlan(proEndedWorkspace(), Plan::Enterprise)->assertDontSeeInHtml('60 days');
});

it('drops the extension offer once the trial was extended', function (): void {
    $workspace = proEndedWorkspace(['trial_extended_at' => now()->subWeek()]);
    Company::factory()->count(3)->create(['workspace_id' => $workspace->id, 'creation_source' => CreationSource::WEB]);

    $mail = ProEndedMail::afterTrial($workspace);

    $mail->assertHasSubject('Your extended trial for Acme has ended');
    $mail->assertSeeInHtml('Your extended trial for Acme has ended');
    $mail->assertSeeInHtml('Your records are safe. Choose a plan to pick up where you left off.');
    $mail->assertSeeInHtml('Acme is paused. Your records are safe.');
    $mail->assertSeeInHtml('During the trial your team added 3 records.');
    $mail->assertSeeInHtml('Choose a plan');
    $mail->assertSeeInHtml('Questions? Reply to this email.');
    $mail->assertDontSeeInHtml('Extend your trial');
    $mail->assertDontSeeInHtml('Need more time?');
    $mail->assertDontSeeInHtml('mail.pro_ended.');
});

it('keeps the variant chosen when the mail was built, even if the owner extends before it renders', function (): void {
    $workspace = proEndedWorkspace();
    $mail = ProEndedMail::afterTrial($workspace);

    $workspace->forceFill(['trial_extended_at' => now(), 'trial_ends_at' => now()->addDays(7)])->save();

    $mail->assertHasSubject('Your Pro trial for Acme has ended');
    $mail->assertDontSeeInHtml('Extend your trial');
    $mail->assertDontSeeInHtml('extend the trial');
});

it('offers no extension the billing page would refuse', function (): void {
    $mail = ProEndedMail::afterTrial(proEndedWorkspace(['scheduled_deletion_at' => now()->addDays(30)]));

    $mail->assertHasSubject('Your Pro trial for Acme has ended');
    $mail->assertSeeInHtml('Choose a plan');
    $mail->assertDontSeeInHtml('Extend your trial');
    $mail->assertDontSeeInHtml('Need more time?');
    $mail->assertDontSeeInHtml('extend the trial');
});

it('tells the team what they did during the trial', function (): void {
    $workspace = proEndedWorkspace();
    Company::factory()->count(2)->create(['workspace_id' => $workspace->id, 'creation_source' => CreationSource::WEB]);

    ProEndedMail::afterTrial($workspace)->assertSeeInHtml('During the trial your team added 2 records.');
    ProEndedMail::afterTrial(proEndedWorkspace(['trial_extended_at' => now()->subWeek()]))->assertDontSeeInHtml('During the trial');
});

it('leaves the usage line out of the subscription mail', function (): void {
    $workspace = proEndedWorkspace();
    Company::factory()->create(['workspace_id' => $workspace->id, 'creation_source' => CreationSource::WEB]);

    $mail = ProEndedMail::afterSubscription($workspace);

    $mail->assertDontSeeInHtml('During the trial');
    $mail->assertDontSeeInHtml('Questions? Reply to this email.');
    $mail->assertDontSeeInHtml(__('mail.trial_ending.keeps', ['credits' => number_format(Plan::Pro->credits())]));
    $mail->assertDontSeeInHtml('Extend your trial');
});

it('names the ended subscription rather than a trial', function (): void {
    $mail = ProEndedMail::afterSubscription(proEndedWorkspace());

    $mail->assertHasSubject(__('mail.pro_ended.subscription_ended.subject'));
    $mail->assertSeeInHtml(__('mail.pro_ended.subscription_ended.heading', ['workspace' => 'Acme']));
    $mail->assertSeeInHtml(__('mail.pro_ended.paused', ['workspace' => 'Acme']));
    $mail->assertDontSeeInHtml('mail.pro_ended.');

    expect($mail->envelope()->subject)->not->toStartWith('mail.');
});

it('offers to restart the managed plan that ended instead of selling Pro', function (Plan $plan, string $label, array $attributes): void {
    $workspace = proEndedWorkspace($attributes);
    $mail = ProEndedMail::afterManagedPlan($workspace, $plan);
    $contactUrl = route('contact', ['plan' => $plan->value]);

    $mail->assertHasSubject("Your {$label} plan has ended");
    $mail->assertSeeInHtml("{$label} for Acme has ended");
    $mail->assertSeeInHtml(__('mail.pro_ended.managed_ended.restore', ['plan' => $label]));
    $mail->assertSeeInHtml(__('mail.pro_ended.managed_ended.cta'));
    $mail->assertSeeInHtml($contactUrl);
    $mail->assertSeeInText(__('mail.pro_ended.managed_ended.cta').': '.$contactUrl);
    $mail->assertDontSeeInHtml('mail.pro_ended.');
    $mail->assertDontSeeInHtml('Questions? Reply to this email.');

    foreach (['Subscribe to Pro', 'Cloud Pro', 'Upgrade to Pro', 'return to Pro', 'Pro keeps'] as $proCopy) {
        $mail->assertDontSeeInHtml($proCopy);
        $mail->assertDontSeeInText($proCopy);
    }
})->with([
    'enterprise' => [Plan::Enterprise, 'Enterprise', []],
    'grandfathered enterprise' => [Plan::Enterprise, 'Enterprise', ['hosted_free_grandfathered_at' => now()->subYear()]],
]);

it('groups the credit count the way the owner language does', function (): void {
    $mail = ProEndedMail::afterTrial(proEndedWorkspace(['paused_at' => now()]))->locale('de');

    $mail->assertSeeInHtml('2.000 Credits pro Monat');
});

it('links the managed plan mail to the contact page in the owner language', function (): void {
    $mail = ProEndedMail::afterManagedPlan(proEndedWorkspace(), Plan::Enterprise)->locale('de');

    $mail->assertSeeInHtml(url('/de/contact').'?plan='.Plan::Enterprise->value);
});

it('keeps the pause notice in the managed plan mail', function (): void {
    $mail = ProEndedMail::afterManagedPlan(proEndedWorkspace(), Plan::Enterprise);

    $mail->assertSeeInHtml(__('mail.pro_ended.paused', ['workspace' => 'Acme']));
    $mail->assertSeeInHtml('Your records are safe. Talk to us to restart Enterprise.');
});

it('tells a grandfathered workspace it is back on Cloud Free, not paused', function (): void {
    $mail = ProEndedMail::afterTrial(proEndedWorkspace(['hosted_free_grandfathered_at' => now()->subYear()]));

    $mail->assertSeeInHtml(__('mail.pro_ended.grandfathered', ['workspace' => 'Acme']));
    $mail->assertSeeInHtml(__('mail.pro_ended.cta_grandfathered'));
    $mail->assertDontSeeInHtml(__('mail.pro_ended.paused', ['workspace' => 'Acme']));
    $mail->assertDontSeeInHtml('Extend your trial');
    $mail->assertSeeInHtml(__('mail.pro_ended.preheader_grandfathered'));
});

it('says email and calendar sync are paused only when the workspace has a mailbox', function (): void {
    $workspace = proEndedWorkspace();

    ProEndedMail::afterTrial($workspace)->assertDontSeeInHtml(__('mail.pro_ended.mailbox_sync_paused'));

    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $workspace->id]));

    ProEndedMail::afterTrial($workspace)->assertSeeInHtml(__('mail.pro_ended.mailbox_sync_paused'));
});

it('says mailbox sync resumes with the managed plan, not a subscription', function (): void {
    $workspace = proEndedWorkspace();
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $workspace->id]));

    $mail = ProEndedMail::afterManagedPlan($workspace, Plan::Enterprise);

    $mail->assertSeeInHtml(__('mail.pro_ended.managed_ended.mailbox_sync_paused', ['plan' => 'Enterprise']));
    $mail->assertDontSeeInHtml(__('mail.pro_ended.mailbox_sync_paused'));
});
