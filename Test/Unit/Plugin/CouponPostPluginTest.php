<?php
declare(strict_types=1);

namespace Furman\CouponMessage\Test\Unit\Plugin;

use Furman\CouponMessage\Logger\Logger;
use Furman\CouponMessage\Model\Config;
use Furman\CouponMessage\Model\CouponEvaluator;
use Furman\CouponMessage\Model\MessageResolver;
use Furman\CouponMessage\Plugin\CouponPostPlugin;
use Magento\Checkout\Controller\Cart\CouponPost;
use Magento\Checkout\Model\Cart;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Message\Collection;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Only the exact Magento error is removed; without it nothing is added.
 */
class CouponPostPluginTest extends TestCase
{
    private const NATIVE = 'The coupon code "ABC" is not valid.';

    private function message(string $text, bool $sticky = false): MessageInterface
    {
        $message = $this->createStub(MessageInterface::class);
        $message->method('getType')->willReturn(MessageInterface::TYPE_ERROR);
        $message->method('getText')->willReturn($text);
        $message->method('getIsSticky')->willReturn($sticky);

        return $message;
    }

    private function runPlugin(Collection $messages, int $expectedNotices): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn ($key) => $key === 'coupon_code' ? 'ABC' : null
        );

        $manager = $this->createMock(ManagerInterface::class);
        $manager->method('getMessages')->willReturn($messages);
        $manager->expects(self::exactly($expectedNotices))->method('addNoticeMessage')->with('Replacement');

        $quote = $this->createStub(Quote::class);
        $quote->method('getCustomerGroupId')->willReturn(2);
        $quote->method('getCustomerId')->willReturn(7);
        $cart = $this->createStub(Cart::class);
        $cart->method('getQuote')->willReturn($quote);

        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getWebsiteId')->willReturn(3);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('getMessageType')->willReturn('notice');

        $evaluator = $this->createMock(CouponEvaluator::class);
        $evaluator->expects(self::once())->method('evaluate')
            ->with('ABC', 3, 2, 7)
            ->willReturn(CouponEvaluator::STATUS_NOT_APPLICABLE);

        $resolver = $this->createStub(MessageResolver::class);
        $resolver->method('resolve')->willReturn('Replacement');

        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('error');

        $plugin = new CouponPostPlugin(
            $request,
            $manager,
            $cart,
            $storeManager,
            $config,
            $evaluator,
            $logger,
            $resolver,
            new Escaper()
        );
        $plugin->afterExecute($this->createStub(CouponPost::class), null);
    }

    public function testRemovesOnlyExactNativeErrorAndAddsReplacement(): void
    {
        $other = $this->message('Your coupon could not be saved.');
        $messages = new Collection();
        $messages->addMessage($this->message(self::NATIVE));
        $messages->addMessage($other);

        $this->runPlugin($messages, 1);

        self::assertSame([$other], $messages->getItems());
    }

    public function testAddsNothingWithoutNativeError(): void
    {
        $other = $this->message('Your coupon could not be saved.');
        $messages = new Collection();
        $messages->addMessage($other);

        $this->runPlugin($messages, 0);

        self::assertSame([$other], $messages->getItems());
    }

    /**
     * clear() keeps sticky messages, so re-adding them must be skipped: each message appears once.
     */
    public function testStickyMessagesAreNotAddedTwice(): void
    {
        $sticky = $this->message('Sticky notice.', true);
        $other = $this->message('Your coupon could not be saved.');
        $messages = new Collection();
        $messages->addMessage($this->message(self::NATIVE));
        $messages->addMessage($sticky);
        $messages->addMessage($other);

        $this->runPlugin($messages, 1);

        self::assertSame([$sticky, $other], $messages->getItems());
    }
}
