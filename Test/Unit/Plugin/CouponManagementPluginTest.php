<?php
declare(strict_types=1);

namespace Furman\CouponMessage\Test\Unit\Plugin;

use Furman\CouponMessage\Logger\Logger;
use Furman\CouponMessage\Model\Config;
use Furman\CouponMessage\Model\CouponEvaluator;
use Furman\CouponMessage\Model\MessageResolver;
use Furman\CouponMessage\Plugin\CouponManagementPlugin;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\CouponManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * REST and GraphQL coupon message replacement.
 */
class CouponManagementPluginTest extends TestCase
{
    /** Core's error for a code that does not exist or cannot be applied (untranslated). */
    private const CORE_MESSAGE = "The coupon code isn't valid. Verify the code and try again.";

    private function plugin(
        CouponEvaluator $evaluator,
        ?string $message,
        int $itemsCount = 1,
        int $expectedErrors = 0,
        ?int $customerId = 7,
        ?string $expectedLog = null,
        ?\Throwable $repositoryError = null
    ): CouponManagementPlugin {
        $quote = $this->createStub(Quote::class);
        $quote->method('getItemsCount')->willReturn($itemsCount);
        $quote->method('getStoreId')->willReturn(1);
        $quote->method('getCustomerGroupId')->willReturn(2);
        $quote->method('getCustomerId')->willReturn($customerId);
        $repository = $this->createStub(CartRepositoryInterface::class);
        if ($repositoryError !== null) {
            $repository->method('getActive')->willThrowException($repositoryError);
        } else {
            $repository->method('getActive')->willReturn($quote);
        }

        $store = $this->createStub(Store::class);
        $store->method('getWebsiteId')->willReturn(3);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn(true);

        $resolver = $this->createStub(MessageResolver::class);
        $resolver->method('resolve')->willReturn($message);

        $logger = $this->createMock(Logger::class);
        $logger->expects(self::exactly($expectedErrors))->method('error');
        if ($expectedLog !== null) {
            $config->method('isLogEnabled')->willReturn(true);
            $logger->expects(self::once())->method('debug')->with($expectedLog);
        } else {
            $logger->expects(self::never())->method('debug');
        }

        return new CouponManagementPlugin($repository, $storeManager, $config, $evaluator, $resolver, $logger);
    }

    private function evaluator(string $status): CouponEvaluator
    {
        $evaluator = $this->createStub(CouponEvaluator::class);
        $evaluator->method('evaluate')->willReturn($status);

        return $evaluator;
    }

    private function thrownBy(CouponManagementPlugin $plugin, NoSuchEntityException $original): \Throwable
    {
        try {
            $plugin->aroundSet(
                $this->createStub(CouponManagementInterface::class),
                static function () use ($original) {
                    throw $original;
                },
                5,
                'ABC'
            );
        } catch (NoSuchEntityException $e) {
            return $e;
        }

        self::fail('Expected NoSuchEntityException.');
    }

    private function coreError(): NoSuchEntityException
    {
        return new NoSuchEntityException(new Phrase(self::CORE_MESSAGE));
    }

    public function testSuccessIsUnchanged(): void
    {
        $evaluator = $this->createMock(CouponEvaluator::class);
        $evaluator->expects(self::never())->method('evaluate');

        $result = $this->plugin($evaluator, 'Replacement')->aroundSet(
            $this->createStub(CouponManagementInterface::class),
            static fn ($cartId, $code) => $cartId === 5 && $code === 'ABC',
            5,
            'ABC'
        );

        self::assertTrue($result);
    }

    public function testUnknownCodeRethrowsSameException(): void
    {
        $original = $this->coreError();
        $plugin = $this->plugin($this->evaluator(CouponEvaluator::STATUS_UNKNOWN), null);

        self::assertSame($original, $this->thrownBy($plugin, $original));
    }

    public function testKnownCodeThrowsOurMessage(): void
    {
        $original = $this->coreError();
        $evaluator = $this->createMock(CouponEvaluator::class);
        $evaluator->expects(self::once())->method('evaluate')
            ->with('ABC', 3, 2, 7)
            ->willReturn(CouponEvaluator::STATUS_EXPIRED);

        $thrown = $this->thrownBy($this->plugin($evaluator, 'Replacement'), $original);

        self::assertNotSame($original, $thrown);
        self::assertSame('Replacement', $thrown->getMessage());
        self::assertSame($original, $thrown->getPrevious());
    }

    public function testLogsCustomerIdAndReplacedAction(): void
    {
        $plugin = $this->plugin(
            $this->evaluator(CouponEvaluator::STATUS_EXPIRED),
            'Replacement',
            1,
            0,
            7,
            'code=ABC store=1 website=3 customer=7 status=' . CouponEvaluator::STATUS_EXPIRED . ' action=replaced'
        );

        $this->thrownBy($plugin, $this->coreError());
    }

    public function testLogsGuestAndNativeAction(): void
    {
        $plugin = $this->plugin(
            $this->evaluator(CouponEvaluator::STATUS_UNKNOWN),
            null,
            1,
            0,
            null,
            'code=ABC store=1 website=3 customer=guest status=' . CouponEvaluator::STATUS_UNKNOWN . ' action=native'
        );

        $this->thrownBy($plugin, $this->coreError());
    }

    public function testEmptyCartRethrowsSameException(): void
    {
        $original = $this->coreError();
        $plugin = $this->plugin($this->evaluator(CouponEvaluator::STATUS_EXPIRED), 'Replacement', 0);

        self::assertSame($original, $this->thrownBy($plugin, $original));
    }

    public function testEvaluatorFailureRethrowsSameExceptionAndLogsError(): void
    {
        $original = $this->coreError();
        $evaluator = $this->createStub(CouponEvaluator::class);
        $evaluator->method('evaluate')->willThrowException(new \RuntimeException('boom'));

        self::assertSame($original, $this->thrownBy($this->plugin($evaluator, 'Replacement', 1, 1), $original));
    }

    /** A missing or inactive cart writes nothing to the log and rethrows the original exception. */
    public function testMissingCartRethrowsSameExceptionWithoutLogging(): void
    {
        $original = $this->coreError();
        $evaluator = $this->createMock(CouponEvaluator::class);
        $evaluator->expects(self::never())->method('evaluate');
        $plugin = $this->plugin(
            $evaluator,
            'Replacement',
            1,
            0,
            7,
            null,
            new NoSuchEntityException(new Phrase('No such entity.'))
        );

        self::assertSame($original, $this->thrownBy($plugin, $original));
    }

    /** Only core's "isn't valid" error is replaced; any other NoSuchEntityException passes through. */
    public function testOtherNoSuchEntityIsRethrownUnchangedWithoutEvaluating(): void
    {
        $original = new NoSuchEntityException(new Phrase('Some other entity is missing.'));
        $evaluator = $this->createMock(CouponEvaluator::class);
        $evaluator->expects(self::never())->method('evaluate');
        $plugin = $this->plugin($evaluator, 'Replacement', 1, 0, 7, null);

        self::assertSame($original, $this->thrownBy($plugin, $original));
    }
}
