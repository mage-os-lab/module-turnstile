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

Contracts that are not PHP types and therefore carry no `@api` either:

- Provider pool keys `mageos_turnstile` (frontend/adminhtml) and `frontend_mageos_turnstile` / `admin_mageos_turnstile` (global): the global `CaptchaTypeResolver` prefixes the area code; `Model/CaptchaType.php` and the plugin on `IsCaptchaEnabledInterface` rely on that convention.
- Config paths `recaptcha_frontend/type_for/*`, `recaptcha_backend/type_for/*`, `web/{secure,unsecure}/{base_url,base_link_url}`, `web/secure/use_in_adminhtml`, `admin/url/use_custom`, `admin/url/custom`, and the layout of the unprocessed configuration tree (`default` / `websites/<code>` / `stores/<code>`).
- The `rendering` array keys of the UI config, which the frontend JavaScript of this module consumes.
- Storefront JavaScript (RequireJS mixins, no `@api` in JavaScript): `Magento_ReCaptchaFrontendUi/js/reCaptcha` (method names `_loadApi`, `renderReCaptcha`, `initCaptcha`, `initParentForm`, `reCaptchaCallback`, `validateReCaptcha`, `getReCaptchaId`, `getIsInvisibleRecaptcha`, the `-wrapper` / `.g-recaptcha` markup and the template ids `Magento_ReCaptchaFrontendUi/reCaptcha` and `Magento_ReCaptchaCheckout/reCaptcha`), `Magento_ReCaptchaWebapiUi/js/webapiReCaptcha` and the fields `tokens`, `triggers`, `_listeners`, `_isInvisibleType` of `Magento_ReCaptchaWebapiUi/js/webapiReCaptchaRegistry`, `Magento_ReCaptchaCheckoutSalesRule/js/checkout-sales-rule`, `Magento_ReCaptchaPaypal/js/reCaptchaPaypal`, `Magento_Ui/js/view/messages`, and the `.recaptcha-checkout-place-order .g-recaptcha` selector of the core place-order mixin.

## Storefront and admin rendering

- Luma: every form whose type is `mageos_turnstile` renders through the core reCAPTCHA UI components; mixins swap the lifecycle (own `api.js` loader with `render=explicit`, own onload callback, own widget registry, `turnstile.render`/`execute`/`reset`/`remove`) only for instances whose `rendering.provider` is `mageos_turnstile`. Google instances on the same page are untouched; `window.grecaptcha` is never read or defined by Turnstile instances.
- Web API forms (checkout place order and coupon): a trigger drops any earlier token, takes the widget's valid token or runs a new challenge, delivers it to exactly one listener and resets the widget, so a retry after a failed request uses a new token. Turnstile tokens are never stored in the core registry's `tokens` map.
- Appearance `execute` renders with `execution: execute` (token requested on submit); the other appearances run on render.
- Admin login and forgot password: a plugin on `Magento\ReCaptchaUi\Block\ReCaptcha` (adminhtml) swaps in `admin/turnstile.phtml`, which has no inline script and initialises `MageOS_Turnstile/js/admin-turnstile` through `data-mage-init`.
- Language "auto" follows the store (or admin user) locale mapped to a Turnstile language code, falling back to Turnstile's own `auto`.

CI installs the package into currently supported Mage-OS versions and checks DI compilation, PHPUnit, the Magento2 coding standard and Composer advisories. The public Mage-OS Composer repository supplies platform dependencies.
