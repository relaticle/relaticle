---
title: Call MCP tools and filter records
description: Every tool of the Relaticle MCP server, the filter language its list tools read, its schema resources, its CRM Overview prompt and its rate limits.
order: 7
updated: "2026-12-25"
related: [docs/mcp/overview, docs/mcp/any-mcp-client, docs/rest-api/overview]
---

The Relaticle MCP server offers {{ fact:mcp.tool_count }} tools for one workspace's records, follow-up sequences, email and files. List tools for companies, people, opportunities, tasks and notes return up to 25 records a page and accept a JSON `filter` of up to 20 conditions.

## Available tools

The server provides {{ fact:mcp.tool_count }} tools. They cover account context, cross-entity discovery, workspace analysis, full CRUD across five CRM entities, relationship management, follow-up sequences, file uploads, reading synced email, managing email drafts, and sending and scheduling email. A connection without email access sees {{ fact:mcp.tool_count_without_email }} tools.

### Cross-entity discovery

{{ fact:mcp.tools.discovery }}

### Account

{{ fact:mcp.tools.account }}

### Workspace intelligence

{{ fact:mcp.tools.workspace }}

### Companies

{{ fact:mcp.tools.companies }}

### People

{{ fact:mcp.tools.people }}

### Opportunities

{{ fact:mcp.tools.opportunities }}

### Tasks

{{ fact:mcp.tools.tasks }}

### Notes

{{ fact:mcp.tools.notes }}

### Sequences

A sequence is an ordered list of steps, each with a wait before it: an email, a task, a note or a record update. A call is a task whose title says so. An email or task step becomes a task for a workspace member, unless an email step is set to run without a person. A note step and an update step write to the record of the run without a person. No tool sends, approves or retries an email of a sequence. Reading needs read access. Enrolling also needs create, publishing or updating an enrollment needs update, and saving a draft needs all three. Duplicating, archiving, restoring or deleting needs those three and delete.

A tool sees and changes a sequence only as far as its user may in the app. Sharing a sequence, adding files to an email, enrolling more than {{ fact:sequences.max_records }} records in one call and exporting are done in the app only.

{{ fact:mcp.tools.sequences }}

On Relaticle Cloud, these tools need a paid plan. Without one, each call returns an error that says so.

The write tools take up to {{ fact:sequences.max_records }} records in `records` and return one result per record, in the order sent. A record that was refused carries `error`, so read every result.

`list-sequences-tool` filters by `status` (`draft`, `on`, `off` or `archived`), `author_id` and `favorite`, and sorts by `name`, `created_at`, `last_activity` or `in_progress`. It leaves archived sequences out unless you ask for that status.

`manage-sequences-tool` takes the command `duplicated`, `archived`, `restored` or `deleted`. A copy is a new draft with the same steps, settings and description, and with no people, activation or mailbox permission. `archived` turns the sequence off. The people in it go on unless you pass `stop_runs: true`, so ask the user. `restored` leaves it off. `deleted` works only for a sequence that was never published.

To enroll a record, call `preview-enrollment-tool` and pass each `record` it returns to `enroll-records-tool` with a `request_id`. Each result carries a `disposition`: `started`, `pending`, `existing`, `review` or `skip`. Only `started` and `pending` mean an enrollment exists. The other three carry no `error`. `request_id` is an idempotency key, on enrolling and on `update-sequence-run-tool`: a repeat with the same id changes nothing and returns the enrollment as it is now. Use a new id for every new attempt, including after `review`.

When a person has several addresses, the preview says `review` and lists them under `addresses`. Pass the one the user picks as `address`, or an empty string for none. `starts_on` sets the day the first step is planned from. `mailbox_id` sets the mailbox the emails leave from: one of the user's own, from `list-email-accounts-tool`, that the user allowed for the sequence in the app. Without it, the default mailbox of the enrollment owner sends. No tool can use or ask for the mailbox of a teammate.

`publish-sequence-tool` publishes the saved draft and sets `accept_starts`. To turn new enrollments on or off without publishing draft edits, pass `publish: false` with `accept_starts`.

An email step can carry a `subject` and a `body`. Write a variable as `{{recipient.first_name}}`, or `{{recipient.first_name|there}}` to use a fallback when the value is empty. `get-sequence-tool` lists every variable of the workspace under `variables`. `preview-enrollment-tool` returns the text filled in for each record under `messages`. Values are filled in again when a step is due. A number, date or choice shown in the preview is protected: when it changes after enrollment, the run reports `review_needed` with a `hold`, and its owner reviews the new value in the app.

An email step can also hold up to {{ fact:sequences.max_prompts }} texts that AI writes for each person. Give the step `prompts`. Each one takes an `id`, which is a new ULID, an `instruction` and a `length` of `sentence` or `paragraph`. Put `{{ai.<id>}}` where the text belongs in the `body`. It is refused in the `subject` and takes no fallback. Leave `prompts` out to keep the texts of the step. One that the body no longer names is removed. AI writes each text once, when the step is due, from the facts of the record. A preview shows the instruction. A person reads the text before the email leaves, so a step with `mode` `automatic` can't be published with one. On Relaticle Cloud, each text uses 1 AI credit for each person.

Three settings of `save-sequence-tool` cover the emails of a sequence. With `one_conversation`, on by default, each email answers the one before it, under "Re:" and the first subject. `signature`, on by default, adds the default signature of the sending mailbox. `unsubscribe` picks the wording of the unsubscribe link: `default`, `short`, `polite` or `person`. The signature and the link go under the emails that run without a person.

A sequence can end a run on its own. `save-sequence-tool` takes `exit_on_meeting` and `exit_stages`, and `get-sequence-tool` lists the stage choices under `exit_stage_options`. A reply in a conversation linked to the run always ends it. An email that Relaticle sent is linked by itself. So is one that a person sent to the address of the run from the connected mailbox of the assignee or the owner, and it also logs the open email step. A run that ended this way reports `replied`, `meeting_booked` or `stage_reached`.

When an email or a meeting may belong to a run, the run pauses and reports `match_needed` with a `match`. Its `reason` is `ambiguous`, `automatic`, `conversation`, `new_email` or `report`. `new_email` means the person wrote a new email instead of replying. For a reply or a meeting, ask the user whether it was about the run. `update-sequence-run-tool` then takes `contacted` for yes, which ends the run, or `resumed` for no, which continues where it was. A possible bounce is confirmed by the owner in the app. Without an answer the run ends as `finished` after {{ fact:sequences.listen_days }} days. An automatic reply in English that names a return date sets `resumes_at` instead: the run goes on by itself the day after that date.

A sequence can propose records by itself. `save-sequence-tool` takes `trigger`: a company, person or opportunity that is created, or a single-choice field of one that changes into an option. It can carry a `filter` and the `imports` and `mailbox` switches. Changes made in the app, through the API, through MCP and by the assistant always count. Saving or publishing a trigger turns nothing on. An owner or admin turns it on in the app for each published version, and it never proposes records that matched before that. `get-sequence-tool` returns its state under `entry` (`none`, `off`, `review`, `automatic`, `fallback` or `blocked`) and lists the records that wait for a person under `entry.proposals`, each with the reason it matched. A trigger is `blocked` when nobody who turned it on can still enroll records. It then proposes nothing until an owner or admin turns it on again in the app. A proposal starts nothing. To start one, preview and enroll its record like any other, which answers the proposal. No tool turns a trigger on or sets it to start by itself.

An email step can be set to run without a person. Give it the `mode` `draft`, which prepares the email for its sender to review, or `automatic`, which sends it. No tool can allow that. After publishing, an owner or admin reviews and activates the version in the app, and each enrollment owner allows their own mailbox there. Until the version is active, `save-sequence-tool`, `publish-sequence-tool` and `get-sequence-tool` return `automation`, an `automation_note` and a `review_url` to give the user. Enrolling a record in such a version, or resuming its run, needs a connection with email send access, and the run stays tied to that connection. A connection can do both only when its own user is the enrollment owner, and a step of this kind cannot be reassigned. When the published version only creates tasks while an earlier version is still activated for records in progress, `automation` reads `earlier`.

When a step of this kind is due and every check passes, it produces one email, sent from the mailbox chosen at enrollment. With `draft`, the run reports `approval_needed` until that sender approves the exact message in the app. The sender can edit the message there first, for this one recipient. The outcome `skipped` sends nothing and goes on with the next step, unless the step is required. With `automatic`, or after the approval, the run reports `queued`. It moves on only when the email is recorded as sent, from the time it really left. `list-sequence-runs-tool` returns the email under `delivery`: its `state` (`review`, `queued`, `sending`, `sent`, `failed`, `uncertain` or `cancelled`), its `sender`, its `recipient` and the `error` of a failed send. Pausing or stopping the run cancels an email that is still queued, and never one already handed to the mail provider. When a check fails, nothing is sent and the run reports `automation_held` with an `automation_hold`. The reason `send_failed` means the mail provider refused the email: the owner fixes what `delivery.error` names and checks again in the app, and the same email is queued for the next sending time. The reason `uncertain` means the provider may have accepted the email without confirming it. It is never sent again by itself. The owner looks in the Sent folder, then marks it as sent or sends it again in the app.

A step of kind `note` adds a note with its `body` to the record of the run. A step of kind `update` sets or clears fields of that record. Pass `entity` (`company`, `people` or `opportunity`) and `changes`, which takes `name` and `custom_attributes`, where `null` clears a value. Both kinds run as the enrollment owner, so the published version needs the same activation in the app. They need no mailbox, and a connection needs no email send access for a version that sends no email. An update step never overwrites a value that changed after the run started. The run then reports `automation_held` with the reason `change_conflict`, and `change` lists each field with its value at enrollment, now and proposed. Only the enrollment owner confirms the change, in the app. The outcome `skipped` keeps the value as it is now.

`update-sequence-run-tool` takes the command `opted_out` when a recipient asked for no more email. It puts the address of the enrollment on the do-not-email list of the workspace. No email step that runs without a person goes to that address again, on any sequence, and a reminder still becomes a task. The enrollment keeps its state, and one without an address refuses the command. A recipient can also unsubscribe with the link in the email, and a hard bounce puts the address on the list. An address that unsubscribed with the link stays on it. An owner or admin can remove any other address, in the app. `list-sequence-runs-tool` reports `suppressed` for such an address. A due step for it is held with the reason `suppressed`, and `skipped` moves past it unless the step is required. A due step of this kind for an enrollment without an address is held with the reason `address`, and `skipped` moves past it the same way. `preview-enrollment-tool` says `review` for a suppressed address when the version has steps that run without a person. When the version only creates tasks, the record starts and carries a notice under `notices`. A delivery report that does not clearly say the address failed for good reports `match_needed`, like an uncertain reply.

An email step can wait for a moment before it goes on. The run then reports `wait`. A reminder only ever reports `ai_text`:

| `wait` | What the step waits for |
|---|---|
| `sync_stale` | The sending mailbox to sync its incoming mail, so a reply can still stop the run |
| `signals` | New incoming mail to be checked for replies |
| `pace` | Its turn. Sequence emails leave a mailbox at least {{ fact:sequences.gap_minutes }} minutes apart, during the sending hours, follow-ups first |
| `conversation` | Outlook to link the earlier email it answers. After a day it leaves as a new email |
| `outbox_full` | Room in the outbox of the sender |
| `outbox` | The outbox to send the queued email |
| `ai_text` | AI to write the text for this person. It takes a few minutes |
| `approval` | The sender to approve the email in the app |

All but `approval` clear by themselves. When incoming mail may be missing, the step is held with a reason that starts with `sync_`. `automation_hold.recovery` then names what the mailbox owner does in the app, and `preview-enrollment-tool` says `review` for that owner until it is done.

When AI could not write a text, the run reports `automation_held` with the reason `ai_failed`, or `ai_credits` when the workspace has no AI credits left. `automation_hold.recovery` is `retry_text`. Nothing was sent, and a failed text uses no credit. The owner checks again in the app, or `skipped` moves past the step unless it is required.

`sequence-report-tool` returns the totals of one sequence over the enrollments the user may see. `from` and `to` are the first and the last day, as `YYYY-MM-DD`, and keep the enrollments that started in between. Without them the report covers the whole life of the sequence. `statuses` counts each enrollment once by where it stands now: `waiting`, `review`, `paused`, `held`, `failed`, `active` or `finished`. The seven add up to `runs` under any filter, and `opened` counts the enrollments all filters open. `events` counts recorded outcomes and says how many enrollments hold one: `emails_sent`, `replies`, `contacts_made`, `meetings`, `opt_outs` and `bounces`. `exits` splits the finished enrollments by why they ended. `contacts_made` counts the times a person logged that they reached the recipient, which also ends the run as `contacted`. An exit is not a success. Each total carries `criteria`. Pass them to `list-sequence-runs-tool` to get the enrollments behind it. Enrollments with no owner are listed under the owner `none`.

The report also returns rates, each as `count` of `of`. They count people, so a person with several enrollments counts once.

| Field | What it holds |
|---|---|
| `reply_rate` | The people who replied, of the people who got an email. `null` while no mailbox is connected, because no reply can be found then. Never read that as 0% |
| `contact_rate` | The people whose run ended as `contacted`, `replied` or `meeting_booked`, of the people who started |
| `steps` | For each step, the people who got there, the emails sent and the reply rate. A reply belongs to the last email sent before it |
| `owners` | For each owner, the enrollments and both rates |
| `weeks` | The people who started in each week, named by its Monday, and how many of them replied |
| `deleted` | The enrollments whose record or person was deleted. No other number holds them |

### Email

These tools appear only for a connection that was given email access. The reading tools show the synced email its user may see, at the sharing level the mailbox owner chose, plus the user's own drafts and outbox. The mailbox, draft, send and outbox tools work on the user's own mailboxes and emails.

The two reading tools need read access. The mailbox tool appears for a connection allowed to draft or send, and the three draft tools for one allowed to draft. The send, cancel, reschedule and retry tools need the send permission and a role that may send through an assistant. A scheduled send never goes out sooner than the hold. An email goes to at most {{ fact:mcp.email_max_recipients }} recipients in total across To, CC and BCC. A user can have up to {{ fact:mcp.email_max_due }} assistant emails due to go out in the next 24 hours. Emails scheduled later don't count toward that limit.

A queued email stays tied to the connection that queued it. It is not sent if that connection is revoked, deleted or expired by its send time. The same happens if its user's role no longer allows sending through an assistant. It then waits in the outbox under **Failed** with the reason.

{{ fact:mcp.tools.email }}

### Files

{{ fact:mcp.tools.files }}

Uploads stay pending for 24 hours. Saving a record whose rich-editor body embeds the file claims it; unclaimed files are purged.

## List and write records

Entity list tools take `filter`, `sort`, `include`, `fields`, `compact_links`, `per_page` (default 15, maximum 25) and `page`. `sort` is an object with `field` and `direction` (`asc` or `desc`). `include` names related records or relationship counts. A to-many relationship returns at most 10 records per item, newest first, and `relationship_meta` gives its total. A list tool refuses any other argument. To find records by words across every entity, use the `search` tool.

For a shorter list, pass `"fields": ["name", "custom_attributes.amount"]`. You still get record IDs, URLs and requested counts. A missing amount returns `null`. Set `compact_links` to `true` for linked IDs and names, plus the stage for opportunities. Omit both options for full details.

`sort` takes a native field or a custom attribute that holds one value. A field that holds a list, such as email, phone, link or tags, cannot be sorted.

List responses include `page`, `per_page`, `total`, `has_more`, and `next_page`. Create and update tools accept `custom_attributes` as key-value pairs. A write stores a phone in E.164 form, a domain as a bare host, and a date-time as its UTC instant. A date with no time written to a date and time attribute is stored as the start of that day in the timezone of the token user. A time with no offset is still read as UTC.

A record link attribute takes a list of record IDs, and the list replaces every link the attribute holds. Send the whole list. `[]` or `null` removes every link. Some links let a record belong to only one other record. Naming a record that another record already holds fails with the holder's name. To move the record, pass `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Filter records

Pass `filter` to a list tool to narrow the records it returns. A filter is a JSON object. The [REST API](/developers/rest-api) and Rela, the built-in AI assistant, read the same filter.

Every key in a filter is one of these:

| Key | Meaning |
|---|---|
| `$and`, `$or`, `$not` | Logic |
| `$eq`, `$in`, `$contains` and the other operators | A test on the field or relation around it |
| A native field such as `name` or `created_at` | A condition on one of the record's own columns |
| A relation such as `company` or `assignees` | A condition on linked records |
| `custom_attributes` | Conditions on your custom attributes, keyed by field code |
| A sub-field such as `domain` | One part of an email or link value |

A key that starts with `$` is a keyword. Every other key is a name. There is no shorthand: `{"stage": "Won"}` is an error, and so is an operator without its `$`.

Native fields and relations sit at the top level. Custom attributes sit under `custom_attributes`, so a custom attribute coded `name` never collides with the native `name`.

### Native fields and relations

| Entity | Filter names |
|---|---|
| Companies | Native fields `name`, `created_at`, `updated_at`, `creation_source`. Record relations `people`, `opportunities`. Member relations `creator`, `accountOwner`. |
| People | Native fields `name`, `created_at`, `updated_at`, `creation_source`. Record relation `company`. Member relation `creator`. |
| Opportunities | Native fields `name`, `created_at`, `updated_at`, `creation_source`, `stale_days`, `is_open`. Record relations `company`, `contact`, `tasks`, `notes`. Member relation `creator`. |
| Tasks | Native fields `title`, `created_at`, `updated_at`, `creation_source`, `assigned_to_me`, `is_open`, `company_history`. Record relations `companies`, `people`, `opportunities`. Member relations `creator`, `assignees`. |
| Notes | Native fields `title`, `created_at`, `updated_at`, `creation_source`, `company_history`. Record relations `companies`, `people`, `opportunities`. Member relation `creator`. |

`is_open` takes `{"$eq": true}` or `{"$eq": false}`. Missing stages and statuses count as open. Opportunity filters need a stage marked won to use `is_open`.

For open opportunities with no open task, use `{"is_open":{"$eq":true},"$not":{"tasks":{"is_open":{"$eq":true}}}}`. Pass the same `filter` to `aggregate-opportunities-tool` for counts and amounts across all pages. The summary counts open opportunities without an open task and those without any task or note. Only direct links count.

On tasks and notes, `companies` matches direct links. Use `{"company_history":{"$in":["01J8Z4Y6T5Q2M9N3B7K1W0X8VD"]}}` with a company ID to include its people and opportunities. Each result appears once and shows its direct links.

`name` and `title` take the text operators. `created_at` and `updated_at` take the date and time operators. A date operand is `YYYY-MM-DD` or an ISO 8601 date-time such as `2026-10-01T09:30:00Z`, and any other format is an error. A date-time with an offset, such as `2026-10-01T13:00:00+05:00`, is read as the same instant in UTC. A date without a time covers that whole day in the timezone of the token user, which the identity tool returns, on these fields and on a custom date and time field. `creation_source` is a single choice with the values `web`, `sample`, `import`, `api`, `mcp`, `chat`, `mailbox`, `system` and `sequence`. `stale_days` matches opportunities by whole days without activity, as in `{"$gte": 30}`. `assigned_to_me` takes `{"$eq": true}`.

### Combine conditions

- Keys in one object combine with AND.
- `$or` takes a list of condition objects and returns records that match any of them.
- `$and` takes a list too. Use it when one object would need two `$or` keys.
- `$not` takes one condition object. It returns every record that object does not return, including records where the field is empty.
- An empty `$and` or `$or` list, an empty `$not` object and an empty relation node are errors. An empty filter means no filter.

### Filter through a relation

A relation node holds the same filter grammar, applied to the related records. The names inside it belong to the related entity.

- Record relations take `$in`, `$not_in` (record IDs) and `$is_empty`, or conditions on the related record.
- Member relations take `$in`, `$not_in` (member IDs) and `$is_empty`. Member names and emails are not filterable. Someone who has left the workspace counts as no member, so a record they created matches `{"creator": {"$is_empty": true}}`.
- A to-many relation matches when at least one related record matches. Every condition in one relation node applies to the same related record. To find records with none, wrap the node in `$not`.
- Relations nest at most 2 levels, such as `company` then `people`.

### Operators by field type

Native fields take the operators of the field type they match. `$is_empty` takes `true` or `false`.

| Field type | Operators |
|---|---|
| Single choice (select, status, radio, toggle buttons), `creation_source` | `$eq`, `$in`, `$not_in`, `$is_empty` |
| Multi choice (multi select, checkbox list), tags | `$has_any`, `$has_none`, `$is_empty` |
| Record, relationship | `$has_any`, `$has_none`, `$contains`, `$is_empty` |
| Email, phone, link, domain | `$has_any`, `$has_none`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Text | `$eq`, `$in`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Number, currency, date, date and time | `$eq`, `$gt`, `$gte`, `$lt`, `$lte`, `$is_empty` |
| Checkbox, toggle | `$eq`, `$is_empty` |

Email and link fields also take a `domain` sub-field with `$in` and `$not_in`. It matches the domain of each value, so `{"domain": {"$in": ["canva.com"]}}` finds every address at `canva.com`. A domain is a bare host. A path, user or port is an error.

Long text, rich text and color fields take no filter. Neither does an older encrypted or inactive field.

### How values match

- Choice values take the option label or its ID. An unknown label returns an error listing the valid labels. An ambiguous label asks for the option ID.
- Email and link values match in any letter case. A link also matches with or without its scheme, so `acme.com/team` finds `https://acme.com/team`.
- Domain values match as a bare host or a full URL, with or without `www.`, so `https://www.acme.com/about` finds `acme.com`.
- Phone values match in any format. A phone operand needs a country code, such as `+1 415 555 0100`. An operand without one returns the error `phone_number needs a country code, for example +1 415 555 0100.`
- Tags match the exact stored value.
- A record or relationship field takes the IDs of the records it links to. `$contains` on it matches part of a linked record's name.
- `$contains`, `$starts_with` and `$ends_with` ignore letter case. On a field that holds several values, they match when any value matches. They compare the operand as typed against the value as stored. A phone is stored as `+14155550100`, with an extension as `;ext=12` and no spaces, so `+1415` matches and `+1 415` does not. A link keeps a scheme only when one was typed, so `https://acme` matches `https://acme.com/team` and `acme` does not. A domain is stored as a bare host, without a scheme or `www.`.
- On a text field, `$eq` and `$in` match the whole value, letter case included.
- `$not_in` and `$has_none` also match records where the field is empty.
- A record field link to a deleted record counts as no link.

### Filter limits

A filter holds at most 20 conditions, counted as every operator at any depth. It nests `$and`, `$or` and `$not` at most 3 levels and relations at most 2 levels. A list holds at most 100 values.

### Examples

Opportunities worth at least 10,000 that sit in Proposal/Price Quote or Negotiation/Review. The condition outside `$or` combines with it by AND.

```json
{
  "custom_attributes": {"amount": {"$gte": 10000}},
  "$or": [
    {"custom_attributes": {"stage": {"$eq": "Proposal/Price Quote"}}},
    {"custom_attributes": {"stage": {"$eq": "Negotiation/Review"}}}
  ]
}
```

Opportunities at companies with the `icp` toggle on. `company` is a relation, so its node holds conditions on the company, including its custom attributes.

```json
{"company": {"custom_attributes": {"icp": {"$eq": true}}}}
```

People with an email address at one domain. This works the same for a link field.

```json
{"custom_attributes": {"emails": {"domain": {"$in": ["canva.com"]}}}}
```

Stage labels and field codes belong to your workspace. Call `get-crm-schema-tool` to read yours.

### Read the filter vocabulary

`get-crm-schema-tool` returns `filterable_fields` for one entity type. It holds three parts:

- Each native field and relation by name, with its `type`, `operators` and an `example`. Relations add the related `entity`. `creation_source` adds its `values`. Relations and computed filters add an `operand` that states what they accept.
- `types` maps each custom attribute type present in your workspace to its `operators`, its `matching` rule, its `partial_matching` rule where it has one, and any `sub_fields`. A type whose values you type freely also carries an `example`, and a choice type carries it on the field instead.
- `custom_attributes` lists each filterable custom attribute by code, with its `name` and `type`. A choice field also carries its `options` and an `example` built from them.

### Filter errors

An invalid filter returns an error that names the part to fix. For example, an unknown custom attribute code returns `"stagee" is not a filterable custom attribute on opportunity. Available: amount, close_date, stage.` A bare operator returns `Operators start with $. Use $eq.`

The flat names of the earlier filter no longer exist. Inside `filter`, keys such as `search`, `created_after`, `company_id` and `assignee_ids` return an error that names the replacement, for example `company_id was replaced. Use company (or companies) with $in.` The same names sent beside `filter` return that error too.

{#schema-resources}
## Schema resources

The server exposes five schema resources that describe each entity's fields, including any custom attributes your workspace has configured, plus a summary resource:

| Resource URI | Description |
|---|---|
| `relaticle://schema/company` | Company fields and custom attributes |
| `relaticle://schema/people` | People fields and custom attributes |
| `relaticle://schema/opportunity` | Opportunity fields and custom attributes |
| `relaticle://schema/task` | Task fields and custom attributes |
| `relaticle://schema/note` | Note fields and custom attributes |
| `relaticle://summary/crm` | Record counts, the pipeline by stage, open opportunities without an open task or without any task or note, and task status |

Resource support varies by MCP client. Use `get-crm-schema-tool` before a custom attribute write when your client does not expose resources automatically.

## CRM Overview prompt

The server includes a built-in prompt, `crm-overview-prompt`. It gives the agent a snapshot of the workspace: record counts for each entity and the companies and people created most recently.

## Example prompts

Once connected, try these in your AI assistant:

- "List all my companies"
- "Create a new company called Acme Corp"
- "Show me the people at company X"
- "Create a task to follow up with John next week"
- "Give me an overview of my CRM"
- "Update the name of company X to Y"
- "Delete the task with ID abc-123"

## Troubleshooting

### Unauthorized or 401 error

The token is wrong, expired or deleted, and the server answers `{"message":"Unauthenticated."}`. Create a new one under **Access Tokens** in your avatar menu and update the client.

### Invalid ability provided

The token lacks the permission the tool needs, such as **Delete** for a delete tool. Open **Access Tokens** from your avatar menu, click **Edit Permissions** (the lock icon) on the token's row, and tick it.

### No data returned

The MCP server scopes all data to the workspace associated with your token. Make sure the token was created for the correct workspace and that the workspace has data.

### Connection refused

Check that the client points at `{{ fact:mcp.url }}`.

### Custom attributes not showing

Custom attributes are workspace-specific. If you don't see them, confirm they're configured for your workspace in **Settings > Custom attributes**. Then call `get-crm-schema-tool` for the entity type.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Tool requests | {{ fact:mcp.limits }} per minute per authenticated user. On Relaticle Cloud, plans with higher API limits raise it by the same factor |
| OAuth sign-in endpoints | 20 per minute per IP address |
| Records per page | 25, with 15 when `per_page` is left out |
| Filter size | 20 conditions, 3 levels of logic, 2 levels of relations and 100 values in a list |
| Record link attribute | {{ fact:links.max_ids }} record IDs in one value |
| Email recipients | {{ fact:mcp.email_max_recipients }} in total across To, CC and BCC |
| Assistant emails due | {{ fact:mcp.email_max_due }} per user within the next 24 hours |
| Pending uploads | Purged after 24 hours unless a record claims them |
| Meetings | Not exposed |
