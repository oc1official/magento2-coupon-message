<?php
declare(strict_types=1);

namespace Furman\CouponMessage\Test\Unit\Model;

use Furman\CouponMessage\Model\Config;
use Furman\CouponMessage\Model\CouponEvaluator;
use Furman\CouponMessage\Model\MessageResolver;
use PHPUnit\Framework\TestCase;

/**
 * An empty configured text gives the default, a custom one wins, a disabled flag gives null.
 */
class MessageResolverTest extends TestCase
{
    private const CASES = [
        CouponEvaluator::STATUS_NOT_APPLICABLE => [
            'handleNotApplicable',
            'getNotApplicableMessage',
            'This discount code is valid, but your cart does not meet its conditions (for example the products or the minimum order value).',
        ],
        CouponEvaluator::STATUS_EXPIRED => [
            'handleExpired',
            'getExpiredMessage',
            'This discount code has expired.',
        ],
        CouponEvaluator::STATUS_USED_UP => [
            'handleUsedUp',
            'getUsedUpMessage',
            'This discount code has already been used the maximum number of times.',
        ],
    ];

    private function resolve(string $status, bool $enabled, string $text): ?string
    {
        $config = $this->createStub(Config::class);
        foreach (self::CASES as [$flag, $getter]) {
            $config->method($flag)->willReturn($enabled);
            $config->method($getter)->willReturn($text);
        }

        return (new MessageResolver($config))->resolve($status, 1);
    }

    public function testEmptyTextGivesDefault(): void
    {
        foreach (self::CASES as $status => [, , $default]) {
            self::assertSame($default, $this->resolve($status, true, ''));
        }
    }

    public function testCustomTextWins(): void
    {
        foreach (array_keys(self::CASES) as $status) {
            self::assertSame('Own text', $this->resolve($status, true, 'Own text'));
        }
    }

    public function testDisabledFlagOrUnknownGivesNull(): void
    {
        foreach (array_keys(self::CASES) as $status) {
            self::assertNull($this->resolve($status, false, 'Own text'));
        }
        self::assertNull($this->resolve(CouponEvaluator::STATUS_UNKNOWN, true, 'Own text'));
    }

    /**
     * Flag name => [getter, status, distinct text]. Every getter returns a different text,
     * so a wrong flag or a wrong getter for a status shows up as a wrong text.
     */
    private const FLAG_GETTERS = [
        'handleNotApplicable' => ['getNotApplicableMessage', CouponEvaluator::STATUS_NOT_APPLICABLE, 'Text for not applicable'],
        'handleExpired' => ['getExpiredMessage', CouponEvaluator::STATUS_EXPIRED, 'Text for expired'],
        'handleUsedUp' => ['getUsedUpMessage', CouponEvaluator::STATUS_USED_UP, 'Text for used up'],
    ];

    /**
     * @param array<string,bool> $flags flag name => switch value
     */
    private function resolveWithDistinctTexts(string $status, array $flags): ?string
    {
        $config = $this->createStub(Config::class);
        foreach (self::FLAG_GETTERS as $flag => [$getter, , $text]) {
            $config->method($flag)->willReturn($flags[$flag]);
            $config->method($getter)->willReturn($text);
        }

        return (new MessageResolver($config))->resolve($status, 1);
    }

    public function testEachStatusUsesItsOwnTextWhenAllFlagsAreOn(): void
    {
        $flags = array_fill_keys(array_keys(self::FLAG_GETTERS), true);
        foreach (self::FLAG_GETTERS as [, $status, $text]) {
            self::assertSame($text, $this->resolveWithDistinctTexts($status, $flags), "status $status");
        }
    }

    public function testExactlyOneFlagOffAffectsOnlyItsOwnStatus(): void
    {
        foreach (array_keys(self::FLAG_GETTERS) as $offFlag) {
            $flags = array_fill_keys(array_keys(self::FLAG_GETTERS), true);
            $flags[$offFlag] = false;

            foreach (self::FLAG_GETTERS as $flag => [, $status, $text]) {
                $expected = $flag === $offFlag ? null : $text;
                self::assertSame(
                    $expected,
                    $this->resolveWithDistinctTexts($status, $flags),
                    "flag $offFlag off, status $status"
                );
            }
        }
    }
}
