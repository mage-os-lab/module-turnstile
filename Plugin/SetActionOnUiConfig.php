<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Plugin;

use Magento\ReCaptchaUi\Model\UiConfigResolverInterface;
use MageOS\Turnstile\Model\ActionMapper;
use MageOS\Turnstile\Model\CaptchaType;

/**
 * Puts the Turnstile action of the form into the widget rendering options.
 */
class SetActionOnUiConfig
{
    /**
     * @param ActionMapper $actionMapper
     */
    public function __construct(
        private readonly ActionMapper $actionMapper
    ) {
    }

    /**
     * Set the form action on Turnstile rendering options.
     *
     * @param UiConfigResolverInterface $subject
     * @param array $result
     * @param string $key
     * @return array
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGet(UiConfigResolverInterface $subject, array $result, string $key): array
    {
        if (($result['rendering']['provider'] ?? null) !== CaptchaType::CODE) {
            return $result;
        }
        $result['rendering']['action'] = $this->actionMapper->map($key);
        return $result;
    }
}
