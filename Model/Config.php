<?php
/**
 * Furman_CouponMessage
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Furman\CouponMessage\Model\Config\Source\MessageType;

class Config
{
    private const XML_PATH = 'furman_couponmessage/general/';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->flag('enabled', $storeId);
    }

    public function isLogEnabled(?int $storeId = null): bool
    {
        return $this->flag('log_enabled', $storeId);
    }

    public function getMessageType(?int $storeId = null): string
    {
        $value = (string) $this->value('message_type', $storeId);

        return $value !== '' ? $value : MessageType::TYPE_NOTICE;
    }

    public function handleNotApplicable(?int $storeId = null): bool
    {
        return $this->flag('handle_not_applicable', $storeId);
    }

    public function getNotApplicableMessage(?int $storeId = null): string
    {
        return trim((string) $this->value('message_not_applicable', $storeId));
    }

    public function handleExpired(?int $storeId = null): bool
    {
        return $this->flag('handle_expired', $storeId);
    }

    public function getExpiredMessage(?int $storeId = null): string
    {
        return trim((string) $this->value('message_expired', $storeId));
    }

    public function handleUsedUp(?int $storeId = null): bool
    {
        return $this->flag('handle_used_up', $storeId);
    }

    public function getUsedUpMessage(?int $storeId = null): string
    {
        return trim((string) $this->value('message_used_up', $storeId));
    }

    /**
     * @return mixed
     */
    private function value(string $field, ?int $storeId)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    private function flag(string $field, ?int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
