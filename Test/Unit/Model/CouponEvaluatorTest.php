<?php
declare(strict_types=1);

namespace Furman\CouponMessage\Test\Unit\Model;

use Furman\CouponMessage\Model\CouponEvaluator;
use Magento\Framework\DataObject;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\SalesRule\Model\Coupon;
use Magento\SalesRule\Model\CouponFactory;
use Magento\SalesRule\Model\ResourceModel\Coupon\Usage;
use Magento\SalesRule\Model\ResourceModel\Coupon\UsageFactory;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Rule\Customer as RuleCustomer;
use Magento\SalesRule\Model\Rule\CustomerFactory as RuleCustomerFactory;
use Magento\SalesRule\Model\RuleFactory;
use PHPUnit\Framework\TestCase;

class CouponEvaluatorTest extends TestCase
{
    private const WEBSITE = 1;
    private const GROUP = 2;

    /** Usage object handed to the coupon usage loader by the last evaluate() call. */
    private ?DataObject $usageObject = null;

    /** Arguments of the per-customer loaders recorded by the last evaluate() call. */
    private array $calls = [];

    /**
     * @param array<string,mixed> $couponData
     * @param array<string,mixed> $ruleData
     * @param array<string,mixed> $usageData     counter of coupon per customer (coupon_id, times_used)
     * @param array<string,mixed> $ruleCustData  counter of rule per customer (id, times_used)
     */
    private function evaluate(
        array $ruleData = [],
        array $couponData = [],
        ?int $customerId = null,
        array $usageData = [],
        array $ruleCustData = [],
        int $websiteId = self::WEBSITE,
        int $groupId = self::GROUP
    ): string {
        $couponData += [
            'id' => 10, 'rule_id' => 5, 'type' => 0, 'usage_limit' => 0, 'times_used' => 0,
            'usage_per_customer' => 0, 'expiration_date' => null,
        ];
        // Plain test double: the evaluator must not read the coupon's expiration date at all.
        $coupon = new class($couponData) extends Coupon {
            public function __construct(private array $data)
            {
            }

            public function loadByCode($code)
            {
                return $this;
            }

            public function getId()
            {
                return $this->data['id'];
            }

            public function getRuleId()
            {
                return $this->data['rule_id'];
            }

            public function getType()
            {
                return $this->data['type'];
            }

            public function getUsageLimit()
            {
                return $this->data['usage_limit'];
            }

            public function getTimesUsed()
            {
                return $this->data['times_used'];
            }

            public function getUsagePerCustomer()
            {
                return $this->data['usage_per_customer'];
            }

            public function getExpirationDate()
            {
                return $this->data['expiration_date'];
            }
        };
        $couponFactory = $this->createMock(CouponFactory::class);
        $couponFactory->method('create')->willReturn($coupon);

        $rule = $this->createMock(Rule::class);
        $rule->method('load')->willReturnSelf();
        $ruleData += [
            'id' => 5, 'coupon_type' => 2, 'use_auto_generation' => 0,
            'website_ids' => [self::WEBSITE], 'group_ids' => [self::GROUP], 'is_active' => 1,
            'from_date' => null, 'to_date' => null, 'uses_per_customer' => 0,
        ];
        $rule->method('getId')->willReturn($ruleData['id']);
        $rule->method('getCouponType')->willReturn($ruleData['coupon_type']);
        $rule->method('getUseAutoGeneration')->willReturn($ruleData['use_auto_generation']);
        $rule->method('getWebsiteIds')->willReturn($ruleData['website_ids']);
        $rule->method('getCustomerGroupIds')->willReturn($ruleData['group_ids']);
        $rule->method('getIsActive')->willReturn($ruleData['is_active']);
        $rule->method('getFromDate')->willReturn($ruleData['from_date']);
        $rule->method('getToDate')->willReturn($ruleData['to_date']);
        $rule->method('getUsesPerCustomer')->willReturn($ruleData['uses_per_customer']);
        $ruleFactory = $this->createMock(RuleFactory::class);
        $ruleFactory->method('create')->willReturn($rule);

        $ruleCustomer = $this->createMock(RuleCustomer::class);
        $ruleCustomer->method('loadByCustomerRule')->willReturnCallback(
            function ($customerId, $ruleId) use ($ruleCustomer) {
                $this->calls['loadByCustomerRule'][] = [$customerId, $ruleId];

                return $ruleCustomer;
            }
        );
        $ruleCustomer->method('getId')->willReturn($ruleCustData['id'] ?? null);
        $ruleCustomer->method('getTimesUsed')->willReturn($ruleCustData['times_used'] ?? 0);
        $ruleCustomerFactory = $this->createMock(RuleCustomerFactory::class);
        $ruleCustomerFactory->method('create')->willReturn($ruleCustomer);

        $usageObject = $this->createMock(DataObject::class);
        $usageObject->method('getCouponId')->willReturn($usageData['coupon_id'] ?? null);
        $usageObject->method('getTimesUsed')->willReturn($usageData['times_used'] ?? 0);
        $this->usageObject = $usageObject;
        $this->calls = ['loadByCustomerCoupon' => [], 'loadByCustomerRule' => []];
        $dataObjectFactory = $this->createMock(DataObjectFactory::class);
        $dataObjectFactory->method('create')->willReturn($usageObject);
        $usage = $this->createMock(Usage::class);
        $usage->method('loadByCustomerCoupon')->willReturnCallback(
            function ($object, $customerId, $couponId) use ($usage) {
                $this->calls['loadByCustomerCoupon'][] = [$object, $customerId, $couponId];

                return $usage;
            }
        );
        $usageFactory = $this->createMock(UsageFactory::class);
        $usageFactory->method('create')->willReturn($usage);

        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime('2026-06-15 12:00:00'));

        $evaluator = new CouponEvaluator(
            $couponFactory,
            $ruleFactory,
            $ruleCustomerFactory,
            $timezone,
            $usageFactory,
            $dataObjectFactory
        );

        return $evaluator->evaluate('CODE', $websiteId, $groupId, $customerId);
    }

    public function testValidCouponIsNotApplicable(): void
    {
        $this->assertSame(CouponEvaluator::STATUS_NOT_APPLICABLE, $this->evaluate());
    }

    public function testInactiveRuleOfOtherWebsiteIsUnknown(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_UNKNOWN,
            $this->evaluate(['is_active' => 0, 'website_ids' => [9]])
        );
    }

    public function testInactiveRuleOfThisWebsiteIsUnknown(): void
    {
        $this->assertSame(CouponEvaluator::STATUS_UNKNOWN, $this->evaluate(['is_active' => 0]));
    }

    public function testFutureRuleIsUnknown(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_UNKNOWN,
            $this->evaluate(['from_date' => '2026-06-16'])
        );
    }

    public function testWrongGroupIsUnknown(): void
    {
        $this->assertSame(CouponEvaluator::STATUS_UNKNOWN, $this->evaluate(['group_ids' => [7]]));
    }

    public function testEmptyWebsiteListAndNoCouponRuleAreUnknown(): void
    {
        $this->assertSame(CouponEvaluator::STATUS_UNKNOWN, $this->evaluate(['website_ids' => []]));
        $this->assertSame(CouponEvaluator::STATUS_UNKNOWN, $this->evaluate(['coupon_type' => 1]));
    }

    public function testRuleEndDateInPastIsExpired(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_EXPIRED,
            $this->evaluate(['to_date' => '2026-06-14'])
        );
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(['to_date' => '2026-06-15'])
        );
    }

    /** Magento ignores the coupon's expiration date, so a past one must not make the code expired. */
    public function testPastCouponExpirationDateWithoutRuleEndDateIsNotExpired(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(['to_date' => null], ['expiration_date' => '2026-06-14 00:00:00'])
        );
    }

    public function testCouponGlobalLimitIsUsedUp(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_USED_UP,
            $this->evaluate([], ['usage_limit' => 3, 'times_used' => 3])
        );
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate([], ['usage_limit' => 3, 'times_used' => 2])
        );
    }

    public function testCouponPerCustomerUsesCouponCounter(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_USED_UP,
            $this->evaluate(
                [],
                ['usage_per_customer' => 1],
                77,
                ['coupon_id' => 10, 'times_used' => 1]
            )
        );
        // The rule's counter does not replace the coupon's counter.
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(
                [],
                ['usage_per_customer' => 1],
                77,
                [],
                ['id' => 3, 'times_used' => 5]
            )
        );
    }

    public function testZeroCouponPerCustomerMeansNoLimit(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(
                [],
                ['usage_per_customer' => 0],
                77,
                ['coupon_id' => 10, 'times_used' => 1]
            )
        );
    }

    public function testRulePerCustomerIsUsedUp(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_USED_UP,
            $this->evaluate(['uses_per_customer' => 2], [], 77, [], ['id' => 3, 'times_used' => 2])
        );
        // A coupon limit does not cancel the rule limit.
        $this->assertSame(
            CouponEvaluator::STATUS_USED_UP,
            $this->evaluate(
                ['uses_per_customer' => 2],
                ['usage_per_customer' => 5],
                77,
                ['coupon_id' => 10, 'times_used' => 1],
                ['id' => 3, 'times_used' => 2]
            )
        );
    }

    public function testGuestIgnoresPerCustomerLimits(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(
                ['uses_per_customer' => 1],
                ['usage_per_customer' => 1],
                null,
                ['coupon_id' => 10, 'times_used' => 9],
                ['id' => 3, 'times_used' => 9]
            )
        );
    }

    /** Order: the inactive check runs before the end-date check, so an inactive rule stays unknown. */
    public function testInactiveRuleWithPastToDateIsUnknown(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_UNKNOWN,
            $this->evaluate(['is_active' => 0, 'to_date' => '2026-06-14'])
        );
    }

    /** Order: the website check runs before the usage-limit check, so a foreign website stays unknown. */
    public function testWrongWebsiteWithExhaustedUsageLimitIsUnknown(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_UNKNOWN,
            $this->evaluate(['website_ids' => [9]], ['usage_limit' => 3, 'times_used' => 3])
        );
    }

    /** Order: the customer-group check runs before the end-date check, so a foreign group stays unknown. */
    public function testWrongGroupWithPastToDateIsUnknown(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_UNKNOWN,
            $this->evaluate(['group_ids' => [7], 'to_date' => '2026-06-14'])
        );
    }

    /** Auto-generated rule (3) needs a generated coupon (1). */
    public function testAutoRuleWithManualCouponIsUnknown(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_UNKNOWN,
            $this->evaluate(['coupon_type' => 3], ['type' => 0])
        );
    }

    public function testAutoRuleWithGeneratedCouponIsNotApplicable(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(['coupon_type' => 3], ['type' => 1])
        );
    }

    /** Specific rule with auto-generation (2 + use_auto_generation=1) needs a generated coupon (1). */
    public function testSpecificAutoGenerationRuleWithManualCouponIsUnknown(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_UNKNOWN,
            $this->evaluate(['use_auto_generation' => 1], ['type' => 0])
        );
    }

    public function testSpecificAutoGenerationRuleWithGeneratedCouponIsNotApplicable(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(['use_auto_generation' => 1], ['type' => 1])
        );
    }

    /** Specific rule without auto-generation (2 + use_auto_generation=0) needs a manual coupon (0). */
    public function testSpecificManualRuleWithGeneratedCouponIsUnknown(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_UNKNOWN,
            $this->evaluate(['use_auto_generation' => 0], ['type' => 1])
        );
    }

    public function testSpecificManualRuleWithManualCouponIsNotApplicable(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(['use_auto_generation' => 0], ['type' => 0])
        );
    }

    /** Per-customer loaders get (usage object, customer id, coupon id) and (customer id, rule id). */
    public function testPerCustomerLoadersReceiveArgumentsInExpectedOrder(): void
    {
        $this->assertSame(
            CouponEvaluator::STATUS_NOT_APPLICABLE,
            $this->evaluate(
                ['uses_per_customer' => 2],
                ['usage_per_customer' => 1],
                77,
                ['coupon_id' => 10, 'times_used' => 0],
                ['id' => 3, 'times_used' => 0]
            )
        );

        self::assertCount(1, $this->calls['loadByCustomerCoupon']);
        [$object, $customerId, $couponId] = $this->calls['loadByCustomerCoupon'][0];
        self::assertSame($this->usageObject, $object);
        self::assertSame(77, $customerId);
        self::assertSame(10, $couponId);

        self::assertSame([[77, 5]], $this->calls['loadByCustomerRule']);
    }
}
