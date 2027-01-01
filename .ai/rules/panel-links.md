---
paths:
  - 'app/Web/**'
  - 'packages/*/src/Http/**'
  - 'packages/Cloud/src/Billing/**'
  - 'packages/SystemAdmin/**'
  - 'packages/Cloud/src/Admin/**'
  - 'packages/Cloud/resources/views/filament/**'
---

# Linking from the app or the sysadmin panel to the website

A link to a public marketing or docs route must be built against the primary host, not with a bare
`route()`:

```php
url()->getPublicUrl(route('contact', absolute: false))
```

In a Cloud controller or view model, `PublicPage` does this and picks the reader's language.

`route()` resolves against the *request* host. Public routes carry no domain constraint, so from the app
host (`APP_PANEL_DOMAIN`) it yields `https://app.<domain>/contact`, which `RedirectToPrimaryHost` sends on
to `APP_URL`. In the app that costs a redirect.

In the sysadmin panel it breaks the link. `SystemAdminPanelProvider` calls `->spa()`, Filament's
`is_app_url()` sees a matching host and adds `wire:navigate`, and the fetch then follows the redirect to
another origin. The website sends no `Access-Control-Allow-Origin`, and Livewire's `performFetch` swallows
the CORS error in a bare `.catch(() => {})`. The button goes dead with nothing in the console. This shipped
in PR #654 and reached production. `getPublicUrl` puts the primary host in the href, so Filament omits
`wire:navigate` and the browser navigates natively.

A test only catches this when the two hosts differ. Set `config()->set('app.url', 'https://marketing.test')`
before the request and assert the absolute address, as
`packages/Cloud/tests/Feature/Billing/ReactBillingTest.php` does.
