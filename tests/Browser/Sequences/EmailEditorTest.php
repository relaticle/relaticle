<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Livewire\SequenceEditor;

pest()->group('webkit');

mutates(SequenceEditor::class);

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    [$this->first, $this->later] = [(string) Str::ulid(), (string) Str::ulid()];
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Quote follow-up'], 0);
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, $sequence, ['name' => 'Quote follow-up', 'steps' => [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'mode' => 'automatic', 'subject' => 'Your quote for {{recipient.name}}', 'body' => '<p>Hello</p>'],
        ['id' => $this->later, 'kind' => 'email', 'title' => 'Ask about the price', 'mode' => 'automatic', 'subject' => 'Old subject', 'body' => '<p>Any news?</p>'],
    ]], 1);
    $this->url = "/app/{$this->user->currentWorkspace->slug}/sequences/{$this->sequence->id}";
    $this->saved = fn (int $step) => $this->sequence->refresh()->draft->steps[$step];
});

it('formats an email, adds a link and saves them as they are shown', function (): void {
    $card = "[data-sequence-step=\"$this->first\"]";
    $body = "[data-body=\"$this->first\"] .sequence-field";
    $page = visitAs($this->user, $this->url, 1440, 900)->click($body)->keys($body, 'End')
        ->keys($body, 'Enter')->click("$card [data-format=bulletList]")->typeSlowly($body, 'One', 5)->keys($body, 'Enter')->typeSlowly($body, 'Two', 5)
        ->keys($body, ['Enter', 'Enter'])->click("$card [data-format=strike]")->typeSlowly($body, 'Old', 5)->click("$card [data-format=strike]")
        ->click("$card [data-format=link]")->assertFocused("$card [data-link-form] input")->type("$card [data-link-form] input", 'acme')->keys("$card [data-link-form] input", 'Enter')
        ->assertSeeIn("$card [data-link-form] [role=alert]", 'Enter a web address')
        ->type("$card [data-link-form] input", 'acme.com/offer')->click("$card [data-apply-link]")->assertMissing("$card [data-link-form]")
        ->assertVisible('[data-save-state=saved]');

    expect(($this->saved)(0)->body)->toBe('<p>Hello</p><ul><li><p>One</p></li><li><p>Two</p></li></ul><p><s>Old</s>'
        .'<a href="https://acme.com/offer" rel="noopener noreferrer nofollow" target="_blank">acme.com/offer</a></p>');
});

it('adds an image and a file and shows them again after a reload', function (): void {
    Storage::fake('local');
    Storage::fake('tmp-for-tests');
    $picture = sys_get_temp_dir().'/team-photo.png';
    file_put_contents($picture, UploadedFile::fake()->image('team.png', 120, 60)->getContent());
    $terms = sys_get_temp_dir().'/plain-terms.txt';
    file_put_contents($terms, 'Plain terms');
    $card = "[data-sequence-step=\"$this->first\"]";
    $body = "[data-body=\"$this->first\"] .sequence-field";
    $shown = "document.querySelector('$body img[data-id]')?.naturalWidth";

    $page = visitAs($this->user, $this->url, 1440, 900)->click($body)->keys($body, 'End')
        ->attach("$card [data-image-input]", $picture)->assertVisible("$body img[data-id]")->assertScript($shown, 120)
        ->attach("$card [data-file-input]", $terms)->assertSeeIn("$card [data-step-files]", 'plain-terms.txt')
        ->assertVisible('[data-save-state=saved]');

    $step = ($this->saved)(0);
    expect($step->body)->toMatch('~^<p>Hello<img data-id="email-attachments/[^"]+\.png" alt="team-photo" /></p>$~')
        ->and(array_column($step->attachments, 'name'))->toBe(['plain-terms.txt']);

    $page->refresh()->assertVisible("$body img[data-id]")->assertScript($shown, 120)->assertVisible('[data-save-state=saved]')
        ->click($body)->keys($body, 'End')->typeSlowly($body, ' there', 5)->assertVisible('[data-save-state=saved]')
        ->click("$card [data-remove-file]")->assertMissing("$card [data-step-files]")->assertVisible('[data-save-state=saved]')
        ->assertNoJavaScriptErrors();
    expect(($this->saved)(0))->attachments->toBe([])->body->toContain('<img data-id=')->toContain('there');
});

it('shows the subject a later email is sent under and keeps its own', function (): void {
    $own = "[data-subject=\"$this->later\"] .sequence-field";
    $first = "[data-subject=\"$this->first\"] .sequence-field";
    $same = "[data-sequence-step=\"$this->later\"] [data-same-conversation]";
    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible($same)
        ->assertSeeIn($own, 'Your quote for')->assertDontSeeIn($own, 'Old subject')->assertAttribute($own, 'contenteditable', 'false')
        ->assertScript("getComputedStyle(document.querySelector('$own p'), '::before').content", '"Re: "')
        ->click($first)->typeSlowly($first, ' again', 5)->assertSeeIn($own, 'again')
        ->assertVisible('[data-save-state=saved]');
    expect(($this->saved)(1)->subject)->toBe('Old subject');

    $page->click('[data-tab=settings]')->assertVisible('[data-email-setting=conversation]')->keys('[data-email-setting=conversation]', 'Space')
        ->assertAttribute('[data-email-setting=conversation]', 'aria-checked', 'false')->assertVisible('[data-save-state=saved]')
        ->click('[data-tab=steps]')->assertSeeIn($own, 'Old subject')->assertAttribute($own, 'contenteditable', 'true')->assertMissing($same)
        ->assertNoJavaScriptErrors();
    expect($this->sequence->refresh()->draft)->oneConversation->toBeFalse()->and(($this->saved)(1)->subject)->toBe('Old subject');
});

it('leaves a text alone when somebody types while another tab is open', function (): void {
    $first = "[data-subject=\"$this->first\"] .sequence-field";
    visitAs($this->user, $this->url, 1440, 900)->click($first)->typeSlowly($first, ' again', 5)->assertVisible('[data-save-state=saved]')
        ->click('[data-tab=settings]')->assertVisible('[data-email-settings]')->keys('body.fi-body', 'x')
        ->click('[data-tab=steps]')->assertVisible($first)->assertDontSeeIn($first, 'againx')
        ->click($first)->keys($first, 'End')->typeSlowly($first, '!', 5)->assertVisible('[data-save-state=saved]');

    expect(($this->saved)(0)->subject)->toBe('Your quote for {{recipient.name}} again!');
});
