<?php
/**
 * Furman_CouponMessage
 *
 * Determines why a discount code was not applied.
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Model;

use Magento\Framework\DataObjectFactory;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\SalesRule\Model\CouponFactory;
use Magento\SalesRule\Model\ResourceModel\Coupon\UsageFactory;
use Magento\SalesRule\Model\Rule\CustomerFactory as RuleCustomerFactory;
use Magento\SalesRule\Model\RuleFactory;

class CouponEvaluator
{
    /**
     * The code does not exist, the rule has no coupon, the coupon type does not fit the rule,
     * the rule does not apply to this website or customer group, the rule is inactive, or it has
     * not started yet. The native message stays.
     */
    public const STATUS_UNKNOWN = 'unknown';

    /** The code exists and is valid, but the cart does not meet the rule's conditions. */
    public const STATUS_NOT_APPLICABLE = 'not_applicable';

    /** The rule's end date (to_date) is in the past. */
    public const STATUS_EXPIRED = 'expired';

    /** A usage limit of the coupon or the customer has been reached. */
    public const STATUS_USED_UP = 'used_up';

    /** Rule coupon types (Magento\SalesRule\Model\Rule::COUPON_TYPE_*). */
    private const RULE_TYPE_NO_COUPON = 1;
    private const RULE_TYPE_SPECIFIC = 2;
    private const RULE_TYPE_AUTO = 3;

    /** Coupon types (Magento\SalesRule\Model\Coupon::TYPE_*). */
    private const COUPON_TYPE_MANUAL = 0;
    private const COUPON_TYPE_GENERATED = 1;

    /**
     * @var CouponFactory
     */
    private $couponFactory;

    /**
     * @var RuleFactory
     */
    private $ruleFactory;

    /**
     * @var RuleCustomerFactory
     */
    private $ruleCustomerFactory;

    /**
     * @var TimezoneInterface
     */
    private $timezone;

    /**
     * @var UsageFactory
     */
    private $usageFactory;

    /**
     * @var DataObjectFactory
     */
    private $dataObjectFactory;

    public function __construct(
        CouponFactory $couponFactory,
        RuleFactory $ruleFactory,
        RuleCustomerFactory $ruleCustomerFactory,
        TimezoneInterface $timezone,
        UsageFactory $usageFactory,
        DataObjectFactory $dataObjectFactory
    ) {
        $this->couponFactory = $couponFactory;
        $this->ruleFactory = $ruleFactory;
        $this->ruleCustomerFactory = $ruleCustomerFactory;
        $this->timezone = $timezone;
        $this->usageFactory = $usageFactory;
        $this->dataObjectFactory = $dataObjectFactory;
    }

    /**
     * Returns one of the STATUS_* constants.
     */
    public function evaluate(
        string $couponCode,
        int $websiteId,
        int $customerGroupId,
        ?int $customerId = null
    ): string {
        $coupon = $this->couponFactory->create()->loadByCode($couponCode);

        if (!$coupon || !$coupon->getId() || !$coupon->getRuleId()) {
            return self::STATUS_UNKNOWN;
        }

        $rule = $this->ruleFactory->create()->load((int) $coupon->getRuleId());

        if (!$rule || !$rule->getId()) {
            return self::STATUS_UNKNOWN;
        }

        if ((int) $rule->getCouponType() === self::RULE_TYPE_NO_COUPON) {
            return self::STATUS_UNKNOWN;
        }

        if (!$this->couponTypeFitsRule($coupon, $rule)) {
            return self::STATUS_UNKNOWN;
        }

        $websiteIds = array_map('intval', (array) $rule->getWebsiteIds());
        if (!in_array($websiteId, $websiteIds, true)) {
            return self::STATUS_UNKNOWN;
        }

        $groupIds = array_map('intval', (array) $rule->getCustomerGroupIds());
        if (!in_array($customerGroupId, $groupIds, true)) {
            return self::STATUS_UNKNOWN;
        }

        if (!$rule->getIsActive()) {
            return self::STATUS_UNKNOWN;
        }

        $today = $this->timezone->date()->format('Y-m-d');

        $from = $rule->getFromDate();
        if ($from && $today < substr((string) $from, 0, 10)) {
            return self::STATUS_UNKNOWN;
        }

        $to = $rule->getToDate();
        if ($to && $today > substr((string) $to, 0, 10)) {
            return self::STATUS_EXPIRED;
        }

        $couponLimit = (int) $coupon->getUsageLimit();
        if ($couponLimit > 0 && (int) $coupon->getTimesUsed() >= $couponLimit) {
            return self::STATUS_USED_UP;
        }

        if ($customerId) {
            $perCustomer = (int) $coupon->getUsagePerCustomer();
            if ($perCustomer > 0) {
                $usage = $this->dataObjectFactory->create();
                $this->usageFactory->create()->loadByCustomerCoupon($usage, $customerId, $coupon->getId());
                if ($usage->getCouponId() && (int) $usage->getTimesUsed() >= $perCustomer) {
                    return self::STATUS_USED_UP;
                }
            }

            $rulePerCustomer = (int) $rule->getUsesPerCustomer();
            if ($rulePerCustomer > 0) {
                $ruleCustomer = $this->ruleCustomerFactory->create()
                    ->loadByCustomerRule($customerId, $rule->getId());
                if ($ruleCustomer->getId() && (int) $ruleCustomer->getTimesUsed() >= $rulePerCustomer) {
                    return self::STATUS_USED_UP;
                }
            }
        }

        return self::STATUS_NOT_APPLICABLE;
    }

    /**
     * Mirrors the combinations Magento accepts:
     * - auto-generated rule (3): generated coupon (1) only;
     * - specific rule (2) with use_auto_generation=1: generated coupon (1) only;
     * - specific rule (2) with use_auto_generation=0: manual coupon (0) only.
     *
     * @param \Magento\SalesRule\Model\Coupon $coupon
     * @param \Magento\SalesRule\Model\Rule $rule
     */
    private function couponTypeFitsRule($coupon, $rule): bool
    {
        $ruleType = (int) $rule->getCouponType();
        $couponType = (int) $coupon->getType();

        if ($ruleType === self::RULE_TYPE_AUTO) {
            return $couponType === self::COUPON_TYPE_GENERATED;
        }

        if ($ruleType === self::RULE_TYPE_SPECIFIC) {
            $expected = (int) $rule->getUseAutoGeneration() === 1
                ? self::COUPON_TYPE_GENERATED
                : self::COUPON_TYPE_MANUAL;

            return $couponType === $expected;
        }

        return false;
    }
}
