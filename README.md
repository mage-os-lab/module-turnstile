# MageOS_Turnstile

Cloudflare Turnstile as captcha type `mageos_turnstile` in the Magento / Mage-OS reCAPTCHA stack (`magento/security-package`). Select it per form under Stores > Configuration > Security > Google reCAPTCHA Storefront / Admin Panel.

Status: proof of concept, not released.

## Operating notes

- **Expected hostnames.** Set them explicitly (Storefront and Admin Panel, "Expected Hostnames") whenever the widget runs on a host that is not a base URL: headless or PWA frontends (use the host of the browser origin, not the Magento API host), or an admin served from a host other than its base URL. Without an explicit list the module uses the base URLs of the website's active store views (storefront) or the custom admin URL, else the `admin` store's secure or unsecure base URL per `web/secure/use_in_adminhtml` (admin). Values are read through Magento's configuration, so `CONFIG__…` environment variables and `app/etc/env.php` overrides apply. A non-blank setting without one valid hostname, or with a literal `{{`, gives an empty policy, and every validation fails with `turnstile-hostname-policy-empty`; it never falls back to base URLs.
- **Placeholder base URLs.** Magento resolves `{{base_url}}` (and `{{unsecure_base_url}}` / `{{secure_base_url}}`) from the request host before the value reaches this module. A stored base URL that still contains a placeholder therefore lets the request choose an accepted hostname: set explicit expected hostnames on such installations, and never put a placeholder into the expected hostnames setting itself, because it is resolved the same way. The admin shows the system message "Cloudflare Turnstile: these stored settings contain a placeholder…" listing the affected `scope:path` entries while either situation exists. Cloudflare's hostname allow-list for the site key remains the primary control.
- **Test keys.** Cloudflare's test secrets are honoured only when both the application mode and `MAGE_MODE` in `app/etc/env.php` are `developer`; then they skip the hostname, action and replay checks. Otherwise a test secret fails with `turnstile-test-key-in-production` and the admin shows a critical system message.
- **Key diagnostics.** A missing or whitespace-padded site key or secret fails as `turnstile-misconfigured` and logs one warning per request naming the cause; keys are never logged.
- **Once-per-request logging.** Warnings such as "test secret configured" and "keys missing" are logged once per shared object instance, which under PHP-FPM means once per request. Long-running workers (queue consumers, application servers) keep the instance, so they log each condition once per process.
- **Transactions.** The replay record is written through the default connection. A third-party caller that validates inside its own database transaction and rolls it back also rolls back the record, so that token can be accepted again.
- **Admin lockout.** Selecting Turnstile for admin login (`user_login`) without backend keys keeps the form enabled and rejects every login (`turnstile-misconfigured`). Recover with `bin/magento security:recaptcha:disable-for-user-login`.

## Non-API dependencies

Classes and interfaces this module references that carry no `@api` annotation:

| Dependency | Where | Reason |
|---|---|---|
| `Magento\Framework\HTTP\ClientFactory` | `Model/SiteVerifier.php` | The spec requires Magento's HTTP client for siteverify; the factory creating `ClientInterface` (`@api`) has no annotation. |
| `Magento\Framework\DB\Adapter\DuplicateException` | `Model/ConsumedTokenStore.php` | The MySQL adapter maps error 1062 to this class; catching it is what makes the replay insert atomic. `AdapterInterface::insertArray()` has no strategy argument in the interface, so `INSERT IGNORE` is not available through `@api` either. |
| `Magento\Framework\Validation\ValidationResultFactory` | `Model/SiteVerifier.php`, `Plugin/DispatchTurnstileValidation.php` | Generated factory of the `@api` class `ValidationResult`, used the same way as the core validator. |
| `Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigExtensionFactory`, `ValidationConfigExtensionInterface` | `Model/ValidationConfigBuilder.php`, plugins | Generated from `etc/extension_attributes.xml` for the `@api` interface `ValidationConfigInterface`; the core reCAPTCHA v3 provider uses the same factory. |
| `Magento\ReCaptchaAdminUi\Model\OptionSource\Type` | `etc/di.xml` | Virtual type of the `@api` class `OptionSource`; the only registry of captcha type options. |
| `Psr\Log\LoggerInterface` | several | PSR-3, not a Magento type. |
| `systemConfigSourceAggregated` (virtual type, marked `@api` in Magento_Config `di.xml`, of `ConfigSourceAggregated`, which has no annotation) | `etc/di.xml` → `Model/ExpectedHostnames.php` | Only read-only source of unprocessed configuration; needed to tell stored base URLs from placeholder values resolved from the request host. Typed as `ConfigSourceInterface` (`@api`). |

Contracts that are not PHP types and therefore carry no `@api` either:

- Provider pool keys `mageos_turnstile` (frontend/adminhtml) and `frontend_mageos_turnstile` / `admin_mageos_turnstile` (global): the global `CaptchaTypeResolver` prefixes the area code; `Model/CaptchaType.php` and the plugin on `IsCaptchaEnabledInterface` rely on that convention.
- Config paths `recaptcha_frontend/type_for/*`, `recaptcha_backend/type_for/*`, `web/{secure,unsecure}/{base_url,base_link_url}`, `web/secure/use_in_adminhtml`, `admin/url/use_custom`, `admin/url/custom`, and the layout of the unprocessed configuration tree (`default` / `websites/<code>` / `stores/<code>`).
- The `rendering` array keys of the UI config, which the frontend JavaScript of this module consumes.
