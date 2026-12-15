<?php

declare(strict_types=1);

namespace Database\Seeders\Showcase;

// Companies are real so their logos resolve; phones use the fictional 555-01xx block.
// Ramp and Retool stay out because the import help page imports them.
final class ShowcaseData
{
    public const string DOMAIN = 'getnorthwind.com';

    public const string TIMEZONE = 'America/New_York';

    /** @var array<string, array{name: string, photo: string}> */
    public const array MEMBERS = [
        'marcus' => ['name' => 'Marcus Reid', 'photo' => 'marcus.jpg'],
        'sofia' => ['name' => 'Sofia Alvarez', 'photo' => 'sofia.jpg'],
        'jonas' => ['name' => 'Jonas Weber', 'photo' => 'jonas.jpg'],
    ];

    /** Invited, not joined yet: the Members list shows the invitation first. */
    public const string INVITED = 'nina@getnorthwind.com';

    /** @var array<string, array{name: string, domain: string, icp: bool, tier: string, vat: ?string, owner: string, age: int}> */
    public const array COMPANIES = [
        'stripe' => ['name' => 'Stripe', 'domain' => 'stripe.com', 'icp' => true, 'tier' => 'Enterprise', 'vat' => 'IE3206488LH', 'owner' => 'marcus', 'age' => 64],
        'linear' => ['name' => 'Linear', 'domain' => 'linear.app', 'icp' => true, 'tier' => 'Mid-market', 'vat' => null, 'owner' => 'jonas', 'age' => 58],
        'notion' => ['name' => 'Notion', 'domain' => 'notion.so', 'icp' => true, 'tier' => 'Mid-market', 'vat' => null, 'owner' => 'jonas', 'age' => 55],
        'figma' => ['name' => 'Figma', 'domain' => 'figma.com', 'icp' => true, 'tier' => 'Enterprise', 'vat' => null, 'owner' => 'marcus', 'age' => 51],
        'airbnb' => ['name' => 'Airbnb', 'domain' => 'airbnb.com', 'icp' => true, 'tier' => 'Enterprise', 'vat' => 'IE9827384L', 'owner' => 'marcus', 'age' => 47],
        'vercel' => ['name' => 'Vercel', 'domain' => 'vercel.com', 'icp' => true, 'tier' => 'Mid-market', 'vat' => null, 'owner' => 'sofia', 'age' => 44],
        'apple' => ['name' => 'Apple', 'domain' => 'apple.com', 'icp' => false, 'tier' => 'Enterprise', 'vat' => 'IE9700053D', 'owner' => 'marcus', 'age' => 41],
        'datadog' => ['name' => 'Datadog', 'domain' => 'datadoghq.com', 'icp' => true, 'tier' => 'Enterprise', 'vat' => null, 'owner' => 'sofia', 'age' => 38],
        'shopify' => ['name' => 'Shopify', 'domain' => 'shopify.com', 'icp' => true, 'tier' => 'Enterprise', 'vat' => null, 'owner' => 'marcus', 'age' => 35],
        'canva' => ['name' => 'Canva', 'domain' => 'canva.com', 'icp' => false, 'tier' => 'Mid-market', 'vat' => null, 'owner' => 'jonas', 'age' => 31],
        'intercom' => ['name' => 'Intercom', 'domain' => 'intercom.com', 'icp' => true, 'tier' => 'Mid-market', 'vat' => 'IE9822134U', 'owner' => 'sofia', 'age' => 28],
        'atlassian' => ['name' => 'Atlassian', 'domain' => 'atlassian.com', 'icp' => true, 'tier' => 'Enterprise', 'vat' => null, 'owner' => 'marcus', 'age' => 26],
        'spotify' => ['name' => 'Spotify', 'domain' => 'spotify.com', 'icp' => false, 'tier' => 'Enterprise', 'vat' => 'SE556703748501', 'owner' => 'sofia', 'age' => 23],
        'supabase' => ['name' => 'Supabase', 'domain' => 'supabase.com', 'icp' => true, 'tier' => 'SMB', 'vat' => null, 'owner' => 'jonas', 'age' => 19],
        'zoom' => ['name' => 'Zoom', 'domain' => 'zoom.us', 'icp' => false, 'tier' => 'Enterprise', 'vat' => null, 'owner' => 'sofia', 'age' => 16],
        'slack' => ['name' => 'Slack', 'domain' => 'slack.com', 'icp' => true, 'tier' => 'Enterprise', 'vat' => null, 'owner' => 'marcus', 'age' => 13],
        'mongodb' => ['name' => 'MongoDB', 'domain' => 'mongodb.com', 'icp' => true, 'tier' => 'Mid-market', 'vat' => null, 'owner' => 'jonas', 'age' => 10],
        'twilio' => ['name' => 'Twilio', 'domain' => 'twilio.com', 'icp' => false, 'tier' => 'Mid-market', 'vat' => null, 'owner' => 'sofia', 'age' => 8],
        'dropbox' => ['name' => 'Dropbox', 'domain' => 'dropbox.com', 'icp' => false, 'tier' => 'Mid-market', 'vat' => null, 'owner' => 'marcus', 'age' => 5],
        'duolingo' => ['name' => 'Duolingo', 'domain' => 'duolingo.com', 'icp' => false, 'tier' => 'SMB', 'vat' => null, 'owner' => 'jonas', 'age' => 3],
    ];

    /** @var array<string, array{name: string, company: string, title: string, phone: string, by: string}> */
    public const array PEOPLE = [
        'maya' => ['name' => 'Maya Patel', 'company' => 'stripe', 'title' => 'Head of Revenue Operations', 'phone' => '+14155550134', 'by' => 'marcus'],
        'daniel' => ['name' => 'Daniel Okafor', 'company' => 'stripe', 'title' => 'Billing Engineering Lead', 'phone' => '+14155550178', 'by' => 'marcus'],
        'lucas' => ['name' => 'Lucas Meyer', 'company' => 'linear', 'title' => 'VP of Sales', 'phone' => '+14155550112', 'by' => 'jonas'],
        'leo' => ['name' => 'Leo Martins', 'company' => 'notion', 'title' => 'Partnerships Manager', 'phone' => '+14155550161', 'by' => 'jonas'],
        'hannah' => ['name' => 'Hannah Brooks', 'company' => 'figma', 'title' => 'Director of Design Operations', 'phone' => '+14155550145', 'by' => 'marcus'],
        'amara' => ['name' => 'Amara Mensah', 'company' => 'airbnb', 'title' => 'Head of Host Tools', 'phone' => '+14155550190', 'by' => 'marcus'],
        'elena' => ['name' => 'Elena Rossi', 'company' => 'vercel', 'title' => 'Director of Partnerships', 'phone' => '+14155550123', 'by' => 'sofia'],
        'grace' => ['name' => 'Grace Liu', 'company' => 'apple', 'title' => 'Developer Relations Manager', 'phone' => '+14085550117', 'by' => 'marcus'],
        'priya' => ['name' => 'Priya Nair', 'company' => 'datadog', 'title' => 'Head of Growth', 'phone' => '+12125550142', 'by' => 'sofia'],
        'jordan' => ['name' => 'Jordan Kim', 'company' => 'shopify', 'title' => 'Senior Account Executive', 'phone' => '+16135550188', 'by' => 'marcus'],
        'noah' => ['name' => 'Noah Fischer', 'company' => 'canva', 'title' => 'Sales Operations Lead', 'phone' => '+14155550156', 'by' => 'jonas'],
        'omar' => ['name' => 'Omar Haddad', 'company' => 'intercom', 'title' => 'Customer Success Manager', 'phone' => '+14155550109', 'by' => 'sofia'],
        'kenji' => ['name' => 'Kenji Tanaka', 'company' => 'atlassian', 'title' => 'Enterprise Account Director', 'phone' => '+14155550173', 'by' => 'marcus'],
        'ingrid' => ['name' => 'Ingrid Lindqvist', 'company' => 'spotify', 'title' => 'Business Development Manager', 'phone' => '+12125550127', 'by' => 'sofia'],
        'tomas' => ['name' => 'Tomás Ruiz', 'company' => 'supabase', 'title' => 'Founding Account Executive', 'phone' => '+14155550195', 'by' => 'jonas'],
        'rachel' => ['name' => 'Rachel Adler', 'company' => 'zoom', 'title' => 'VP of Revenue', 'phone' => '+14085550166', 'by' => 'sofia'],
        'ben' => ['name' => 'Ben Carter', 'company' => 'slack', 'title' => 'Platform Partnerships Lead', 'phone' => '+14155550131', 'by' => 'marcus'],
    ];

    /** @var array<string, array{name: string, company: string, contact: string, stage: string, amount: int, close: int, source: string, by: string}> */
    public const array OPPORTUNITIES = [
        'stripe' => ['name' => 'Stripe Billing Migration', 'company' => 'stripe', 'contact' => 'maya', 'stage' => 'Prospecting', 'amount' => 42000, 'close' => 55, 'source' => 'Inbound', 'by' => 'marcus'],
        'airbnb' => ['name' => 'Airbnb Host Analytics Platform', 'company' => 'airbnb', 'contact' => 'amara', 'stage' => 'Prospecting', 'amount' => 24000, 'close' => 40, 'source' => 'Outbound', 'by' => 'marcus'],
        'notion' => ['name' => 'Notion API Integration', 'company' => 'notion', 'contact' => 'leo', 'stage' => 'Qualification', 'amount' => 18000, 'close' => 30, 'source' => 'Partner', 'by' => 'jonas'],
        'linear' => ['name' => 'Linear Enterprise Rollout', 'company' => 'linear', 'contact' => 'lucas', 'stage' => 'Qualification', 'amount' => 32000, 'close' => 45, 'source' => 'Referral', 'by' => 'jonas'],
        'supabase' => ['name' => 'Supabase Startup Plan', 'company' => 'supabase', 'contact' => 'tomas', 'stage' => 'Qualification', 'amount' => 12500, 'close' => 28, 'source' => 'Inbound', 'by' => 'jonas'],
        'apple' => ['name' => 'Apple Developer Partnership', 'company' => 'apple', 'contact' => 'grace', 'stage' => 'Needs Analysis', 'amount' => 25000, 'close' => 35, 'source' => 'Event', 'by' => 'marcus'],
        'vercel' => ['name' => 'Vercel Partner Program', 'company' => 'vercel', 'contact' => 'elena', 'stage' => 'Needs Analysis', 'amount' => 30000, 'close' => 60, 'source' => 'Partner', 'by' => 'sofia'],
        'canva' => ['name' => 'Canva Teams Expansion', 'company' => 'canva', 'contact' => 'noah', 'stage' => 'Value Proposition', 'amount' => 21000, 'close' => 50, 'source' => 'Outbound', 'by' => 'jonas'],
        'slack' => ['name' => 'Slack Connect Pilot', 'company' => 'slack', 'contact' => 'ben', 'stage' => 'Value Proposition', 'amount' => 19000, 'close' => 70, 'source' => 'Referral', 'by' => 'marcus'],
        'intercom' => ['name' => 'Intercom Support Seats', 'company' => 'intercom', 'contact' => 'omar', 'stage' => 'Id. Decision Makers', 'amount' => 16500, 'close' => 40, 'source' => 'Inbound', 'by' => 'sofia'],
        'zoom' => ['name' => 'Zoom Sales Workspace', 'company' => 'zoom', 'contact' => 'rachel', 'stage' => 'Perception Analysis', 'amount' => 34000, 'close' => 33, 'source' => 'Event', 'by' => 'sofia'],
        'figma' => ['name' => 'Figma Enterprise Plan', 'company' => 'figma', 'contact' => 'hannah', 'stage' => 'Proposal/Price Quote', 'amount' => 56000, 'close' => 21, 'source' => 'Inbound', 'by' => 'marcus'],
        'datadog' => ['name' => 'Datadog Observability Seats', 'company' => 'datadog', 'contact' => 'priya', 'stage' => 'Proposal/Price Quote', 'amount' => 38500, 'close' => 18, 'source' => 'Outbound', 'by' => 'sofia'],
        'shopify' => ['name' => 'Shopify Plus Rollout', 'company' => 'shopify', 'contact' => 'jordan', 'stage' => 'Negotiation/Review', 'amount' => 64000, 'close' => 12, 'source' => 'Referral', 'by' => 'marcus'],
        'atlassian' => ['name' => 'Atlassian Regional Rollout', 'company' => 'atlassian', 'contact' => 'kenji', 'stage' => 'Closed Won', 'amount' => 48000, 'close' => -6, 'source' => 'Event', 'by' => 'marcus'],
        'spotify' => ['name' => 'Spotify Ads Analytics', 'company' => 'spotify', 'contact' => 'ingrid', 'stage' => 'Closed Lost', 'amount' => 27000, 'close' => -12, 'source' => 'Outbound', 'by' => 'sofia'],
    ];

    /** @var list<array{title: string, status: string, priority: string, due: int, by: string, assignees: list<string>, company: string, person?: string, opp?: string, description: string}> */
    public const array TASKS = [
        ['title' => 'Send updated pricing to Maya', 'status' => 'In progress', 'priority' => 'High', 'due' => 1, 'by' => 'marcus', 'assignees' => ['marcus'], 'company' => 'stripe', 'person' => 'maya', 'opp' => 'stripe', 'description' => 'Include the volume tier for 40 seats and the annual prepay discount.'],
        ['title' => 'Follow up on Figma legal review', 'status' => 'To do', 'priority' => 'High', 'due' => -1, 'by' => 'marcus', 'assignees' => ['marcus'], 'company' => 'figma', 'person' => 'hannah', 'opp' => 'figma', 'description' => 'Legal had two redlines on the data processing terms.'],
        ['title' => 'Answer Datadog security questionnaire', 'status' => 'To do', 'priority' => 'High', 'due' => 3, 'by' => 'sofia', 'assignees' => ['sofia', 'jonas'], 'company' => 'datadog', 'person' => 'priya', 'opp' => 'datadog', 'description' => 'Their template has 84 questions. Reuse the answers from the Atlassian review.'],
        ['title' => 'Draft the Linear rollout plan', 'status' => 'In progress', 'priority' => 'Medium', 'due' => 4, 'by' => 'jonas', 'assignees' => ['jonas'], 'company' => 'linear', 'person' => 'lucas', 'opp' => 'linear', 'description' => 'Three phases: sales team first, then customer success, then support.'],
        ['title' => 'Confirm Notion API scope', 'status' => 'In progress', 'priority' => 'Medium', 'due' => 2, 'by' => 'jonas', 'assignees' => ['jonas'], 'company' => 'notion', 'person' => 'leo', 'opp' => 'notion', 'description' => 'Leo wants two-way sync for databases and pages.'],
        ['title' => 'Book the Shopify onsite', 'status' => 'To do', 'priority' => 'Medium', 'due' => 6, 'by' => 'marcus', 'assignees' => ['marcus', 'sofia'], 'company' => 'shopify', 'person' => 'jordan', 'opp' => 'shopify', 'description' => 'Jordan offered the Ottawa office on the 14th or the 16th.'],
        ['title' => 'Intro Tomás to our solutions engineer', 'status' => 'To do', 'priority' => 'Medium', 'due' => 5, 'by' => 'jonas', 'assignees' => ['jonas'], 'company' => 'supabase', 'person' => 'tomas', 'opp' => 'supabase', 'description' => 'He asked about self-hosting and the REST API.'],
        ['title' => 'Send Canva the case studies', 'status' => 'To do', 'priority' => 'Low', 'due' => 9, 'by' => 'jonas', 'assignees' => ['jonas'], 'company' => 'canva', 'person' => 'noah', 'opp' => 'canva', 'description' => 'The two design-team stories from Q3.'],
        ['title' => 'Prepare the Zoom renewal brief', 'status' => 'To do', 'priority' => 'High', 'due' => 12, 'by' => 'sofia', 'assignees' => ['sofia'], 'company' => 'zoom', 'person' => 'rachel', 'opp' => 'zoom', 'description' => 'Usage is up 30% since the pilot. Lead with that.'],
        ['title' => 'Share the Vercel partner deck', 'status' => 'Done', 'priority' => 'Low', 'due' => 2, 'by' => 'sofia', 'assignees' => ['sofia'], 'company' => 'vercel', 'person' => 'elena', 'opp' => 'vercel', 'description' => 'Sent the co-marketing version.'],
        ['title' => 'Kickoff call with Atlassian', 'status' => 'Done', 'priority' => 'Medium', 'due' => 1, 'by' => 'marcus', 'assignees' => ['marcus'], 'company' => 'atlassian', 'person' => 'kenji', 'opp' => 'atlassian', 'description' => 'Onboarding starts with the Sydney team.'],
        ['title' => 'Write up the Spotify loss review', 'status' => 'Done', 'priority' => 'Low', 'due' => 4, 'by' => 'sofia', 'assignees' => ['sofia'], 'company' => 'spotify', 'person' => 'ingrid', 'opp' => 'spotify', 'description' => 'They chose to build in-house. Revisit in Q3.'],
    ];

    /** @var list<array{title: string, body: string, by: string, age: int, company: string, person?: string, opp?: string}> */
    public const array NOTES = [
        ['title' => 'Discovery call recap', 'by' => 'marcus', 'age' => 4, 'company' => 'stripe', 'person' => 'maya', 'opp' => 'stripe', 'body' => '<p>Maya runs revenue operations for 120 sellers. They track renewals in three spreadsheets today.</p><ul><li>Budget is approved for Q1.</li><li>Daniel owns the billing data export.</li><li>Decision by the end of January.</li></ul>'],
        ['title' => 'Security review notes', 'by' => 'sofia', 'age' => 2, 'company' => 'datadog', 'person' => 'priya', 'opp' => 'datadog', 'body' => '<p>Priya needs SSO, an audit log and EU data residency confirmed in writing before procurement signs.</p>'],
        ['title' => 'Pricing objections', 'by' => 'marcus', 'age' => 6, 'company' => 'figma', 'person' => 'hannah', 'opp' => 'figma', 'body' => '<p>Hannah compared us with two vendors on a per-seat basis. The annual prepay closes most of the gap.</p>'],
        ['title' => 'Champion map', 'by' => 'jonas', 'age' => 3, 'company' => 'linear', 'person' => 'lucas', 'opp' => 'linear', 'body' => '<p>Lucas is the champion. The CFO signs above $25k, so we need a business case before the next call.</p>'],
        ['title' => 'Partner program fit', 'by' => 'sofia', 'age' => 7, 'company' => 'vercel', 'person' => 'elena', 'opp' => 'vercel', 'body' => '<p>Elena wants a joint webinar in February and a listing in their integrations directory.</p>'],
        ['title' => 'Why we lost', 'by' => 'sofia', 'age' => 11, 'company' => 'spotify', 'person' => 'ingrid', 'opp' => 'spotify', 'body' => '<p>Their data team will build the reporting in-house. Price was not the reason.</p>'],
    ];
}
