<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Relaticle\Cloud\Marketing\Http\Controllers\ContactController;
use Relaticle\Cloud\Marketing\Http\Requests\ContactRequest;
use Relaticle\Cloud\Marketing\Mail\NewContactSubmissionMail;
use Spatie\Honeypot\EncryptedTime;

mutates(ContactController::class, ContactRequest::class);

it('displays the contact form', function (): void {
    $this->get('/contact')
        ->assertOk()
        ->assertViewIs('cloud::marketing.contact');
});

it('carries the Enterprise offer into the inquiry form', function (): void {
    withHostedBilling();

    $this->get('/contact?plan=enterprise')
        ->assertSee('Let’s plan your Enterprise workspace')
        ->assertSee('From $20,000 / year')
        ->assertSee('Workflow and integrations we need:');
});

it('treats the retired guided setup plan as a general contact', function (): void {
    withHostedBilling();

    $this->get('/contact?plan=setup')
        ->assertOk()
        ->assertSee('Get in touch')
        ->assertDontSee('Guided setup');
});

it('treats a malformed plan parameter as a general contact', function (): void {
    withHostedBilling();

    $this->get('/contact?plan[]=enterprise')
        ->assertOk()
        ->assertSee('Get in touch')
        ->assertDontSee('Let’s plan your Enterprise workspace');
});

it('treats a self-serve plan as a general contact', function (): void {
    withHostedBilling();

    $this->get('/contact?plan=pro')
        ->assertSee('Get in touch')
        ->assertDontSee('Let’s plan your Enterprise workspace');
});

it('preserves the visitor message when an Enterprise inquiry fails validation', function (): void {
    Mail::fake();
    withHostedBilling();

    $this->from('/contact?plan=enterprise')->post('/contact?plan=enterprise', honeypotFields() + [
        'name' => 'Maya Chen',
        'email' => 'invalid-email',
        'message' => 'Keep our Salesforce migration requirements.',
    ])->assertRedirect('/contact?plan=enterprise')->assertSessionHasErrors('email');

    $this->get('/contact?plan=enterprise')
        ->assertSee('Keep our Salesforce migration requirements.')
        ->assertDontSee('Workflow and integrations we need:');

    Mail::assertNothingQueued();
});

it('delivers the Enterprise inquiry details through the contact workflow', function (): void {
    Mail::fake();
    withHostedBilling();
    $message = "We are interested in Relaticle Enterprise.\nIntegrate our Salesforce pipeline with our operations system.\nWorkspace size: 40.\nTarget timeline: November.";

    $this->post('/contact?plan=enterprise', honeypotFields() + [
        'name' => 'Maya Chen',
        'email' => 'maya@gmail.com',
        'company' => 'Northstar Operations',
        'message' => $message,
    ])->assertRedirect('/contact?plan=enterprise')->assertSessionHas('success');

    Mail::assertQueued(NewContactSubmissionMail::class, fn (NewContactSubmissionMail $mail): bool => $mail->data['message'] === $message
        && $mail->data['company'] === 'Northstar Operations');
});

it('keeps the general contact subject and redirect without a managed plan', function (): void {
    Mail::fake();
    withHostedBilling();

    $this->post('/contact?plan=pro', honeypotFields() + [
        'name' => 'Maya Chen',
        'email' => 'maya@gmail.com',
        'message' => 'We want Relaticle set up for our twelve person sales team.',
    ])->assertRedirect('/contact')->assertSessionHas('success');

    Mail::assertQueued(NewContactSubmissionMail::class, fn (NewContactSubmissionMail $mail): bool => $mail->inquiry === null
        && $mail->envelope()->subject === 'New contact: Maya Chen');
});

it('keeps general contact inquiries free of Enterprise sales copy', function (): void {
    withHostedBilling();

    $this->get('/contact?plan=other')
        ->assertDontSee('From $20,000 / year');
});

it('submits the contact form successfully', function (): void {
    Mail::fake();
    config(['honeypot.enabled' => true]);

    $this->post('/contact', honeypotFields() + [
        'name' => 'Jane Doe',
        'email' => 'jane@gmail.com',
        'company' => 'Acme Inc',
        'message' => 'I would like to learn more about your enterprise plan and integrations.',
    ])
        ->assertRedirect('/contact')
        ->assertSessionHas('success')
        ->assertSessionHas('fathom.track_contact_submitted', fn (mixed $id): bool => is_string($id) && Str::isUuid($id));

    Mail::assertQueued(NewContactSubmissionMail::class);
});

it('rejects an invalid submission', function (): void {
    Mail::fake();

    $this->post('/contact', [
        'name' => 'Jane Doe',
        'email' => 'not-an-email',
        'message' => 'Too short.',
    ])
        ->assertSessionHasErrors(['email', 'message'])
        ->assertSessionMissing('fathom.track_contact_submitted');

    Mail::assertNothingQueued();
});

it('silently swallows a submission that fills the honeypot field', function (): void {
    Mail::fake();
    config(['honeypot.enabled' => true]);

    $this->post('/contact', [
        'name' => 'Jane Doe',
        'email' => 'jane@gmail.com',
        'message' => 'I would like to learn more about your enterprise plan and integrations.',
        'my_name' => 'I fill every field I see',
    ])
        ->assertOk()
        ->assertSessionMissing('fathom.track_contact_submitted');

    Mail::assertNothingQueued();
});

it('rejects a submission that carries no honeypot fields at all', function (): void {
    Mail::fake();
    config(['honeypot.enabled' => true]);

    // The shape a scripted POST actually takes: it never rendered the form, so it
    // sends none of the hidden fields. With honeypot_fields_required_for_all_forms
    // left at the package default this check is skipped outright and only a bot
    // polite enough to fill the hidden input is ever caught.
    $this->post('/contact', [
        'name' => 'Jane Doe',
        'email' => 'jane@gmail.com',
        'message' => 'I would like to learn more about your enterprise plan and integrations.',
    ])->assertOk();

    Mail::assertNothingQueued();
});

it('rejects a submission sent faster than a human could have filled the form', function (): void {
    Mail::fake();
    config(['honeypot.enabled' => true]);

    $this->post('/contact', [
        'my_name' => '',
        'valid_from' => (string) EncryptedTime::create(now()->addMinute()),
        'name' => 'Jane Doe',
        'email' => 'jane@gmail.com',
        'message' => 'I would like to learn more about your enterprise plan and integrations.',
    ])->assertOk();

    Mail::assertNothingQueued();
});

/**
 * What a real browser submits: an empty honeypot input plus the encrypted
 * timestamp the form was rendered with, far enough in the past to clear the
 * minimum-fill-time check.
 *
 * @return array<string, string>
 */
function honeypotFields(): array
{
    return [
        'my_name' => '',
        'valid_from' => (string) EncryptedTime::create(now()->subMinute()),
    ];
}

it('names the empty contact fields in the page language', function (string $path, string $name, string $message): void {
    $errors = $this->post($path, honeypotFields())->assertSessionHasErrors(['name', 'message'])->baseResponse->getSession()->get('errors');

    expect($errors->first('name'))->toContain($name)->and($errors->first('message'))->toContain($message);
})->with([
    ['/de/contact', 'Name', 'Nachricht'],
    ['/es/contact', 'nombre', 'mensaje'],
    ['/fr/contact', 'nom', 'message'],
]);

it('shows the email placeholder in the page language', function (string $path, string $placeholder): void {
    $this->get($path)->assertOk()->assertSee('placeholder="'.$placeholder.'"', false);
})->with([
    ['/contact', 'you@company.com'],
    ['/de/contact', 'sie@firma.de'],
    ['/es/contact', 'usted@empresa.com'],
    ['/fr/contact', 'vous@entreprise.fr'],
]);
