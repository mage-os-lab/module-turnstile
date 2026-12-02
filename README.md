# MageOS_Turnstile

Cloudflare Turnstile as captcha type `mageos_turnstile` in the Magento / Mage-OS reCAPTCHA stack (`magento/security-package`). Select it per form under Stores > Configuration > Security > Google reCAPTCHA Storefront / Admin Panel.

Status: proof of concept, not released.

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
- Config paths `recaptcha_frontend/type_for/*`, `recaptcha_backend/type_for/*`, `web/{secure,unsecure}/{base_url,base_link_url}`, `admin/url/use_custom`, `admin/url/custom`.
- The `rendering` array keys of the UI config, which the frontend JavaScript of this module consumes.
