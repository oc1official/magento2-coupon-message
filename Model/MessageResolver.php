<?php
/**
 * Furman_CouponMessage
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Model;

class MessageResolver
{
    private const DEFAULT_NOT_APPLICABLE = 'This discount code is valid, but your cart does not meet its conditions (for example the products or the minimum order value).';
    private const DEFAULT_EXPIRED = 'This discount code has expired.';
    private const DEFAULT_USED_UP = 'This discount code has already been used the maximum number of times.';

    /**
     * @var Config
     */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * Returns the message for a status, or null when the native message should stay.
     */
    public function resolve(string $status, int $storeId): ?string
    {
        switch ($status) {
            case CouponEvaluator::STATUS_NOT_APPLICABLE:
                if (!$this->config->handleNotApplicable($storeId)) {
                    return null;
                }
                $message = $this->config->getNotApplicableMessage($storeId);
                $default = self::DEFAULT_NOT_APPLICABLE;
                break;

            case CouponEvaluator::STATUS_EXPIRED:
                if (!$this->config->handleExpired($storeId)) {
                    return null;
                }
                $message = $this->config->getExpiredMessage($storeId);
                $default = self::DEFAULT_EXPIRED;
                break;

            case CouponEvaluator::STATUS_USED_UP:
                if (!$this->config->handleUsedUp($storeId)) {
                    return null;
                }
                $message = $this->config->getUsedUpMessage($storeId);
                $default = self::DEFAULT_USED_UP;
                break;

            default:
                // STATUS_UNKNOWN - the native message is correct.
                return null;
        }

        return $message !== '' ? $message : (string) __($default);
    }
}
