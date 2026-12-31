<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Presenters;

use App\Contracts\Billing;
use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Enums\WorkspaceCapability;
use App\Filament\Pages\ChatConversation;
use App\Filament\Pages\Dashboard;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordForm;
use Filament\Facades\Filament;
use Relaticle\Chat\Actions\StoreChatAttachment;
use Relaticle\Chat\Data\SetupOption;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Enums\ProposalOutcome;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Chat\Support\ChatProse;

/**
 * What the chat scripts need from the server: addresses, words, icons and the models this member may use.
 * The Livewire chat and the React chat both start from it.
 */
final readonly class ChatClient
{
    public const string CONVERSATION_ID = '__CONVERSATION_ID__';

    public function __construct(
        private ModelRegistry $models,
        private Entitlements $entitlements,
        private Billing $billing,
        private RecordForm $form,
    ) {}

    /**
     * Everything a chat drawn in React starts from, asked for once when the first one opens.
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user, Workspace $workspace): array
    {
        return [
            'settings' => $this->settings(),
            'models' => $this->modelPicker($user),
            'attachments' => $this->attachments(),
            'voice' => $this->voice(),
            'messageEditor' => $this->editor(),
            'prose' => ChatProse::MESSAGE,
            'model' => $user->ai_preferences['default_model'] ?? 'auto',
            'newChatUrl' => $this->newChatUrl($workspace),
            'proposalsUrl' => route('chat.proposals'),
            'imagesUrl' => route('filament.app.records.forms.images', ['tenant' => $workspace, 'records' => RecordPage::Companies]),
            'strings' => $this->words(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return [
            'transcript' => $this->transcript(),
            'send' => $this->send(),
            'stream' => $this->stream(),
            'conversationsUrl' => url('/chat/conversations'),
            'conversationUrlTemplate' => Filament::getTenant() === null ? null : ChatConversation::getUrl(['conversationId' => self::CONVERSATION_ID]),
            'setupButtonIcons' => array_map(static fn (string $icon): string => svg($icon, 'size-4 shrink-0')->toHtml(), array_combine(SetupOption::ICONS, SetupOption::ICONS)),
            'codeCopy' => [
                'copy' => __('Copy code'),
                'copied' => __('Copied'),
                'copyIcon' => svg('lucide-copy', 'size-3.5')->toHtml(),
                'copiedIcon' => svg('lucide-check', 'size-3.5 text-green-600 dark:text-green-400')->toHtml(),
            ],
            'appName' => config('app.name'),
            'texts' => [
                'untitled' => __('Untitled chat'),
                'thinking' => __('Thinking…'),
                'copied' => __('Copied'),
                'copyMessage' => __('Copy message'),
                'cannotEditFast' => __('Cannot edit: sending too fast'),
                'editMessage' => __('Edit message'),
                'cannotEditPending' => __('Cannot edit: pending approval'),
                'cannotRegenerateFast' => __('Cannot regenerate: sending too fast'),
                'regenerate' => __('Regenerate response'),
                'cannotRegeneratePending' => __('Cannot regenerate: pending approval'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function modelPicker(?User $user): array
    {
        $workspace = $user?->currentWorkspace;
        $isMetered = $workspace !== null && $this->entitlements->metersCredits($workspace);
        $plan = $this->entitlements->modelPlan($workspace);
        $paidPlan = $isMetered ? $workspace->currentPlan() : null;

        return [
            'currentPlanLabel' => $isMetered ? $workspace->customerPlanLabel() : null,
            'upgradeUrl' => $workspace !== null && $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::BillingManage) ? $this->billing->url($workspace) : null,
            'allowedModels' => $this->models->allowedIdsFor($plan),
            'paymentLocked' => $paidPlan !== null && $plan instanceof Plan && $plan !== $paidPlan,
            'modelOptions' => $this->models->pickerOptions(),
            // Each icon carries its own size: WebKit collapses an SVG that has only a viewBox inside a flex slot.
            'providerIcons' => array_map(static fn (string $icon): string => svg($icon, 'size-full')->toHtml(), [
                'auto' => 'lucide-sparkles',
                'anthropic' => 'ri-claude-fill',
                'openai' => 'ri-openai-fill',
                'gemini' => 'ri-gemini-fill',
                'ollama' => 'lucide-server',
                'selfhosted' => 'lucide-server',
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attachments(): array
    {
        return [
            'uploadUrl' => route('chat.attachments.store'),
            'deleteUrlTemplate' => route('chat.attachments.destroy', ['attachment' => '__ID__']),
            'maxBytes' => StoreChatAttachment::MAX_KILOBYTES * 1024,
            'texts' => [
                'wrongType' => __('Attach a CSV, TXT or MD file.'),
                'tooLarge' => __('Files up to 10 MB.'),
                'failed' => __('Could not upload that file. Try again.'),
            ],
        ];
    }

    /**
     * Null when voice input is off or its provider has no key, so no button shows that could only fail.
     *
     * @return array<string, string>|null
     */
    public function voice(): ?array
    {
        if (! $this->models->voiceInputAvailable()) {
            return null;
        }

        return ['transcribeUrl' => route('chat.transcribe'), 'unsupportedText' => __('Voice input is not supported in this browser.'),
            'deniedText' => __('Microphone access was blocked. Allow it in your browser settings.'),
            'failedText' => __('Could not transcribe that recording. Try again.'),
            'silentText' => __('No speech was detected.'), ];
    }

    /**
     * @return array<string, mixed>
     */
    public function editor(): array
    {
        return [
            'placeholder' => __('Ask anything...'),
            'mentionTexts' => [
                'listLabel' => __('Mention suggestions'),
                'searching' => __('Searching…'),
                'loadFailed' => __("Couldn't load suggestions."),
                'noMatches' => __('No matches for ":query".'),
                'typeLabels' => [
                    'company' => __('Company'),
                    'people' => __('Person'),
                    'opportunity' => __('Opportunity'),
                    'task' => __('Task'),
                    'note' => __('Note'),
                ],
            ],
        ];
    }

    /** Home is where a chat starts; the full-page chat only shows saved ones. */
    public function newChatUrl(Workspace $workspace): string
    {
        return Dashboard::getUrl(panel: 'app', tenant: $workspace);
    }

    /**
     * @return array<string, mixed>
     */
    private function words(): array
    {
        return [
            'transcript' => $this->transcriptWords(),
            'message' => [
                'not_sent' => __('Not sent'),
                'resend' => __('Resend'),
                'edit' => __('Edit message'),
                'cancel' => __('Cancel'),
                'save' => __('Save & resend'),
                'completed' => __('Completed :time'),
                'sources' => __('Sources'),
                'retry' => __('Retry'),
                'retry_auto' => __('Retry on Auto'),
                'good' => __('Good response'),
                'bad' => __('Bad response'),
            ],
            'feedback' => [
                'title' => __('What went wrong?'),
                'placeholder' => __('Tell us more (optional)'),
                'details' => __('Feedback details'),
                'skip' => __('Skip'),
                'submit' => __('Submit'),
            ],
            'blocks' => ['no_records' => __('No records to show.'), 'no_fields' => __('No fields to show.')],
            'receipt' => $this->receiptWords(),
            'models' => [
                'select' => __('Select AI model'),
                'options' => __('AI model options'),
                'after_payment' => __('Premium models unlock after your first subscription payment.'),
                'on_pro' => __('Available on the Pro plan.'),
                'billing' => __('View billing'),
                'upgrade' => __('Upgrade'),
                'locked' => __('Locked'),
                'pro' => __('Pro'),
            ],
            'composer' => $this->composerWords(),
            'proposal' => $this->proposalWords(),
            'switcher' => [
                'title' => __('Switch conversation'),
                'search' => __('Search conversations'),
                'placeholder' => __('Search conversations...'),
                'results' => __('Conversations'),
                'untitled' => __('Untitled chat'),
                'failed' => __('Could not load your chats. Try again.'),
                'empty' => __("No chats yet. Ask about a deal, a person, or what's overdue."),
            ],
            'search' => [
                'title' => __('Search this conversation'),
                'placeholder' => __('Search this conversation...'),
                'results' => __('Matching messages'),
                'failed' => __('Could not search this conversation. Try again.'),
                'too_short' => __('Type at least two characters to search this conversation.'),
            ],
            'finder' => ['loading' => __('Loading…'), 'no_matches' => __('No matches.')],
            'form' => $this->form->interfaceStrings(),
            'ui' => ['close' => __('Close'), 'cancel' => __('Cancel')],
            'views' => ['back' => __('filament/panel.tables.views.back')],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function transcriptWords(): array
    {
        return [
            'empty' => __('What do you need to know?'),
            'greeting' => __("Ask about a deal, a person, or what's overdue."),
            'greeting_record' => __('Ask about this record, or anything else in your CRM.'),
            'load_earlier' => __('Load earlier messages'),
            'loading_earlier' => __('Loading earlier messages…'),
            'is_thinking' => __('Assistant is thinking'),
            'next_steps' => __('Suggested next steps'),
            'new_tab' => __('onboarding/setup.opens_in_new_tab'),
            'to_latest' => __('Scroll to latest messages'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function receiptWords(): array
    {
        return [
            'cancelled_with' => __('Cancelled with the step it depended on.'),
            'view_record' => __('View :label'),
            'view' => __('View'),
            'progress' => __(':resolved of :total resolved. Review the rest below.'),
            'operations' => ['create' => __('Create'), 'update' => __('Update'), 'delete' => __('Delete')],
            'hide' => __('Hide details of :line'),
            'show' => __('Show details of :line'),
            'left_out' => ProposalOutcome::LeftOut->label(),
            'more' => __('more'),
            'less' => __('less'),
        ];
    }

    /**
     * @return array<string, string|list<string>>
     */
    private function composerWords(): array
    {
        return [
            'too_fast' => __('Sending too fast. Your message will send automatically.'),
            'too_fast_wait' => __('Sending too fast. Sending again in :seconds.'),
            'plan' => __(':plan plan'),
            'forget' => __('Stop referring to :label'),
            'record' => __('Start voice input'),
            'stop_recording' => __('Stop recording'),
            'send' => __('Send message'),
            'stop' => __('Stop generation'),
            'attach' => __('Attach a CSV, TXT or MD file'),
            'detach' => __('Remove attachment'),
            'rows' => [__(':count rows'), __(':count row'), __(':count rows')],
            'dismiss' => __('Dismiss'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function proposalWords(): array
    {
        return [
            'waiting' => __('Proposal awaiting your decision'),
            'keep' => __('Keep'),
            'keep_name' => __('Keep :name'),
            'leave_out' => __('Leave out :name'),
            'edit' => __('Edit :field'),
            'save' => __('Save'),
            'new' => __('new'),
            'own' => __('Own approval'),
            'own_next' => __('you approve it on its own, next'),
            'to' => __('to :recipient'),
            'search_web' => __('Search web:'),
            'deny' => __('Deny'),
            'always_allow' => __('Always allow'),
            'allow' => __('Allow'),
            'linked_from' => __('linked from :step'),
            'open_it' => __('Open it'),
        ];
    }

    /**
     * A display block is built in the locale of whoever sent that turn and then read by everyone,
     * so its headings are translated here for the reader.
     *
     * @return array<string, mixed>
     */
    private function transcript(): array
    {
        $related = [
            '_include_companies' => __('Companies'),
            '_include_people' => __('People'),
            '_include_opportunities' => __('Opportunities'),
            '_include_tasks' => __('Tasks'),
            '_include_notes' => __('Notes'),
        ];
        $named = ['name' => __('Name'), ...$related];
        $titled = ['title' => __('Title'), ...$related];

        return [
            'messagesUrl' => url('/chat/messages'),
            'messageSearchUrlTemplate' => route('chat.conversations.search', ['conversationId' => self::CONVERSATION_ID]),
            'messageSearchUnreachableText' => __('That message is no longer part of this conversation.'),
            'messageSearchStalledText' => __('Could not load enough history to reach that message. Try again.'),
            'todayLabel' => __('Today'),
            'yesterdayLabel' => __('Yesterday'),
            'feedbackDeleteConfirmText' => __('Remove this feedback? Your category and comment will be deleted.'),
            'blockFooterTemplate' => __('Showing :showing of :total'),
            'blockShowAllTemplate' => __('Show all :count rows'),
            'blockShowFewerText' => __('Show fewer'),
            'blockOpenUrlTemplate' => __('Open all :total in :title'),
            'attachmentRowsTemplate' => __(':count rows'),
            'attachmentRowText' => __(':count row', ['count' => 1]),
            'blockTitles' => ['company' => __('Companies'), 'people' => __('People'), 'opportunity' => __('Opportunities'), 'task' => __('Tasks'), 'note' => __('Notes'), 'activity' => __('Activity')],
            'blockColumnLabels' => [
                'company' => $named,
                'people' => $named,
                'opportunity' => $named,
                'task' => $titled,
                'note' => $titled,
                'activity' => ['when' => __('When'), 'record' => __('Record'), 'who' => __('Who'), 'what' => __('What changed')],
            ],
            'blockSortTexts' => $this->sortTexts(),
            'feedbackCategories' => [
                ['value' => 'inaccurate', 'label' => __('Inaccurate')],
                ['value' => 'did_not_follow', 'label' => __("Didn't do what I asked")],
                ['value' => 'too_slow', 'label' => __('Too slow')],
                ['value' => 'other', 'label' => __('Other')],
            ],
            'proposalTexts' => $this->proposalTexts(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sortTexts(): array
    {
        return [
            'newest' => __('Newest first'),
            'oldest' => __('Oldest first'),
            'recentlyUpdated' => __('Recently updated first'),
            'leastRecentlyUpdated' => __('Least recently updated first'),
            'aToZ' => __('A to Z'),
            'zToA' => __('Z to A'),
            'descending' => __('By :column, descending'),
            'ascending' => __('By :column, ascending'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function proposalTexts(): array
    {
        return [
            ...ProposalOutcome::forClient(),
            'receipts' => ProposalEntity::receipts(),
            'waiting' => ProposalOutcome::pluralForms(static fn (int $count): string => trans_choice(':count step is waiting for your decision below.|:count steps are waiting for your decision below.', $count, ['count' => ':count'])),
            'proposeAgain' => __('Propose again'),
            'proposeAgainPrompt' => __('Propose again: :summary'),
            'leftOut' => __(':items left out'),
            'leftOutRecords' => __('left out: :items'),
            'partOf' => __(':done of :total'),
            'more' => __('+:count more'),
            'deletion' => __('deletion'),
            'none' => __('(none)'),
            'cleared' => __(':field cleared'),
            'planLabel' => __(':name (step :step)'),
            'groupCount' => __(':count on :group'),
            'sharedLink' => __('View attributes on :group'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function send(): array
    {
        return [
            'sendUrl' => route('chat.send'),
            'createConversationUrl' => route('chat.conversations.create'),
            'texts' => [
                'sessionExpired' => __('Your session expired. Please sign in again: your message is saved locally.'),
                'paywallHeading' => __("You've used all your AI credits"),
                'paywallReset' => __('Your plan resets on :date.'),
                'paywallTopUp' => __('Add credits to keep chatting.'),
                'paywallAwaitingPayment' => __("Trial credits don't refill. Your plan's monthly credits start with your first subscription payment."),
                'paywallAddCredits' => __('Add credits'),
                'paywallUpgrade' => __('Upgrade'),
                'paywallViewBilling' => __('View billing'),
                'requestError' => __('Error :status: :text'),
                'networkError' => __('Network error. Please try again.'),
                'cancelled' => __('Cancelled.'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stream(): array
    {
        return [
            'texts' => [
                'runningTool' => __('Running tool…'),
                'runningName' => __('Running :name…'),
                'streamError' => __('The assistant encountered an error. Please try again.'),
                'timeout' => __('The assistant took too long to respond.'),
                'retrying' => __('Provider is busy, retrying (attempt :attempt of :max)…'),
                'searchingWebFor' => __('Searching the web for ":query"…'),
                'readingDomain' => __('Reading :domain…'),
                'newChat' => __('New chat'),
            ],
            'toolLabels' => [...$this->readingLabels(), ...$this->proposingLabels()],
            'toolTraceLabels' => $this->traceLabels(),
        ];
    }

    /**
     * Every tool `CrmAssistant::tools()` registers needs a line here or below, or a reader sees its raw name while it runs.
     *
     * @return array<string, string>
     */
    private function readingLabels(): array
    {
        return [
            'list_companies' => __('Searching companies…'),
            'get_company' => __('Reading company details…'),
            'list_people' => __('Searching people…'),
            'get_person' => __('Reading person details…'),
            'list_opportunities' => __('Searching opportunities…'),
            'get_opportunity' => __('Reading opportunity details…'),
            'list_tasks' => __('Searching tasks…'),
            'get_task' => __('Reading task details…'),
            'list_notes' => __('Searching notes…'),
            'get_note' => __('Reading note details…'),
            'search_crm' => __('Searching your CRM…'),
            'get_crm_summary' => __('Reading CRM summary…'),
            'aggregate_crm' => __('Crunching the numbers…'),
            'list_activity' => __('Reading recent activity…'),
            'list_workspace_members' => __('Looking up workspace members…'),
            'list_emails' => __('Searching email…'),
            'get_email' => __('Reading an email…'),
            'list_email_accounts' => __('Checking your mailboxes…'),
            'list_custom_attributes' => __('Reading custom attributes…'),
            'list_saved_views' => __('Reading your saved views…'),
            'get_related_records' => __('Following the links between records…'),
            'search_docs' => __('Searching the documentation…'),
            'guide_to_page' => __('Finding the right page…'),
            'read_attachment_rows' => __('Reading the attached file…'),
            'get_credit_balance' => __('Checking your AI credits…'),
            'request_web_access' => __('Asking to search the web…'),
            'web_search' => __('Searching the web…'),
            'web_fetch' => __('Reading a web page…'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function proposingLabels(): array
    {
        return [
            'create_email_draft' => __('Preparing an email draft…'),
            'send_email' => __('Preparing an email…'),
            'update_email_draft' => __('Preparing a draft update…'),
            'delete_email_draft' => __('Preparing to delete a draft…'),
            'send_email_draft' => __('Preparing to send a draft…'),
            'cancel_email' => __('Preparing to cancel an email…'),
            'reschedule_email' => __('Preparing to reschedule an email…'),
            'retry_email' => __('Preparing to send an email again…'),
            'create_saved_view' => __('Drafting a saved view…'),
            'update_saved_view' => __('Preparing saved view changes…'),
            'create_company' => __('Drafting a company…'),
            'update_company' => __('Preparing company changes…'),
            'delete_company' => __('Preparing company deletion…'),
            'create_person' => __('Drafting a person…'),
            'update_person' => __('Preparing person changes…'),
            'delete_person' => __('Preparing person deletion…'),
            'create_opportunity' => __('Drafting an opportunity…'),
            'update_opportunity' => __('Preparing opportunity changes…'),
            'delete_opportunity' => __('Preparing opportunity deletion…'),
            'create_task' => __('Drafting a task…'),
            'update_task' => __('Preparing task changes…'),
            'delete_task' => __('Preparing task deletion…'),
            'create_note' => __('Drafting a note…'),
            'update_note' => __('Preparing note changes…'),
            'delete_note' => __('Preparing note deletion…'),
            'invite_workspace_member' => __('Preparing a workspace invitation…'),
            'remove_sample_data' => __('Preparing sample data removal…'),
            'create_custom_attribute' => __('Drafting a custom attribute…'),
            'update_custom_attribute' => __('Preparing custom attribute changes…'),
            'set_custom_attribute_options' => __('Preparing attribute option changes…'),
            'delete_custom_attribute' => __('Preparing custom attribute deletion…'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function traceLabels(): array
    {
        return [
            'list_companies' => __('Searched companies'),
            'get_company' => __('Read a company'),
            'list_people' => __('Searched people'),
            'get_person' => __('Read a person'),
            'list_opportunities' => __('Searched opportunities'),
            'get_opportunity' => __('Read an opportunity'),
            'list_tasks' => __('Searched tasks'),
            'get_task' => __('Read a task'),
            'list_notes' => __('Searched notes'),
            'get_note' => __('Read a note'),
            'search_crm' => __('Searched your CRM'),
            'get_crm_summary' => __('Read the CRM summary'),
            'aggregate_crm' => __('Crunched the numbers'),
            'list_activity' => __('Read recent activity'),
            'list_workspace_members' => __('Looked up workspace members'),
            'list_emails' => __('Searched email'),
            'get_email' => __('Read an email'),
            'list_email_accounts' => __('Checked your mailboxes'),
            'list_custom_attributes' => __('Read custom attributes'),
            'search_docs' => __('Searched the documentation'),
            'guide_to_page' => __('Found the right page'),
            'read_attachment_rows' => __('Read the attached file'),
            'get_credit_balance' => __('Checked your AI credits'),
            'web_search' => __('Searched the web'),
            'web_fetch' => __('Read a web page'),
        ];
    }
}
