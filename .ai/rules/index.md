# Project Rules Index

Before planning or editing, check every row for a glob matching the file's path and read every matching rule file. A file may match multiple rows.

| Applies to | Rule file |
| --- | --- |
| app/Mcp/Tools/**, app/Mcp/Schema/**, app/Queries/**, app/Mcp/Resources/**, packages/Chat/src/Tools/**, packages/Chat/src/Services/Tools/**, app/Http/Requests/Api/** | .ai/rules/agent-surfaces.md |
| app/Http/**, routes/** | .ai/rules/boost/http-routes.md |
| app/Livewire/**, resources/views/** | .ai/rules/boost/livewire-views.md |
| database/migrations/** | .ai/rules/boost/migrations.md |
| app/Models/**, database/migrations/** | .ai/rules/boost/models-migrations.md |
| app/Models/** | .ai/rules/boost/models.md |
| tests/** | .ai/rules/boost/tests.md |
| packages/Chat/**, tests/Feature/Chat/**, tests/Browser/Chat/**, tests/Evals/** | .ai/rules/chat.md |
| packages/Cloud/** | .ai/rules/cloud.md |
| config/custom-attributes.php, app/Models/CustomAttribute*.php, app/Rules/ValidCustomAttributes.php, packages/Chat/src/Services/**, packages/ImportWizard/src/Data/EntityLink.php, packages/CustomAttributes/**, app/Enums/CustomAttributes/**, app/Support/CustomAttributes/**, app/Actions/**, app/Jobs/**, app/Http/Middleware/SetApiWorkspaceContext.php, app/Http/Requests/Api/**, app/Mcp/**, packages/Enrichment/** | .ai/rules/custom-attributes.md |
| packages/EmailIntegration/** | .ai/rules/email-integration.md |
| app/Jobs/Email/**, app/Support/Email/** | .ai/rules/email.md |
| app/Filament/**, app/Livewire/**, app/Support/Media/**, app/Actions/Upload/**, app/Mcp/Tools/**, app/Http/Controllers/Media/**, app/Observers/**, app/Jobs/FetchFaviconForCompany.php, app/Services/Favicon/**, app/Console/Commands/**, packages/Chat/src/**, packages/ImportWizard/src/**, packages/EmailIntegration/src/Livewire/**, packages/EmailIntegration/src/Services/EmailTemplateRenderService.php, packages/Cloud/src/**/Filament/**, packages/Cloud/src/**/Livewire/**, packages/Cloud/src/**/Commands/** | .ai/rules/file-uploads.md |
| packages/Cloud/resources/views/marketing/**, packages/Cloud/resources/views/components/marketing/**, packages/Cloud/resources/css/cloud.css, packages/Cloud/resources/js/motion.js | .ai/rules/marketing-design.md |
| app/Models/**, app/Casts/** | .ai/rules/models.md |
| app/Notifications/**, app/Livewire/App/AppDatabaseNotifications.php, app/Contracts/Inbox/**, app/Support/Inbox/**, resources/views/livewire/app/database-notifications.blade.php, resources/views/livewire/app/notifications/**, packages/*/src/Notifications/**, packages/*/src/Inbox/**, packages/Cloud/src/**/Notifications/** | .ai/rules/notifications.md |
| app/Providers/AppServiceProvider.php, app/Services/WorkspaceActivationFacts.php, app/Onboarding/**, app/Actions/Onboarding/**, app/Livewire/App/Onboarding/**, app/Enums/ActivationStep.php, app/Console/Commands/SendSetupNudgeCommand.php, tests/Feature/Onboarding/**, tests/Browser/Onboarding/** | .ai/rules/onboarding.md |
| resources/views/filament/**, app/Filament/**, packages/*/src/Filament/**, packages/*/resources/views/**, packages/Cloud/src/**/Filament/** | .ai/rules/panel-links.md |
| app/Filament/**, app/Livewire/**, app/Enums/PhoneTab.php, resources/css/filament/app/**, resources/js/filament/**, resources/views/filament/**, resources/views/livewire/**, resources/views/vendor/filament/**, packages/Chat/resources/**, packages/CustomAttributes/resources/**, packages/EmailIntegration/resources/**, packages/ImportWizard/resources/**, packages/Cloud/resources/css/filament/app/**, packages/Cloud/resources/views/filament/** | .ai/rules/phone.md |
| app/Queries/**, app/Data/ListQuery.php, app/Mcp/Tools/BaseListTool.php, packages/Chat/src/Tools/BaseReadListTool.php, packages/*/src/Queries/** | .ai/rules/queries.md |
| tests/**, packages/*/tests/**, phpunit.xml, phpunit.ci.xml, bin/test-affected.sh, bin/shard-timings.php, .github/workflows/ci.yml, .github/workflows/rela-evals.yml | .ai/rules/testing.md |
| resources/**, packages/*/resources/**, app/Filament/**, app/Livewire/**, packages/*/src/Filament/**, packages/*/src/Livewire/**, packages/Cloud/src/**/Filament/**, packages/Cloud/src/**/Livewire/**, app/Support/PanelIcons.php, app/Support/IconPath.php, config/blade-lucide-icons.php, vite.config.js, Dockerfile | .ai/rules/ui.md |
