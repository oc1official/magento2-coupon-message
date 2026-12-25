<?php
/**
 * Furman_CouponMessage
 *
 * Replaces Magento's "invalid code" message on the cart page with a precise one
 * when the code exists and is valid, but the cart does not meet the rule's conditions.
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Plugin;

use Magento\Checkout\Controller\Cart\CouponPost;
use Magento\Checkout\Model\Cart;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Store\Model\StoreManagerInterface;
use Furman\CouponMessage\Logger\Logger;
use Furman\CouponMessage\Model\Config;
use Furman\CouponMessage\Model\Config\Source\MessageType;
use Furman\CouponMessage\Model\CouponEvaluator;
use Furman\CouponMessage\Model\MessageResolver;

class CouponPostPlugin
{
    /**
     * @var RequestInterface
     */
    private $request;

    /**
     * @var ManagerInterface
     */
    private $messageManager;

    /**
     * @var Cart
     */
    private $cart;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var CouponEvaluator
     */
    private $evaluator;

    /**
     * @var Logger
     */
    private $logger;

    /**
     * @var MessageResolver
     */
    private $messageResolver;

    /**
     * @var Escaper
     */
    private $escaper;

    public function __construct(
        RequestInterface $request,
        ManagerInterface $messageManager,
        Cart $cart,
        StoreManagerInterface $storeManager,
        Config $config,
        CouponEvaluator $evaluator,
        Logger $logger,
        MessageResolver $messageResolver,
        Escaper $escaper
    ) {
        $this->request = $request;
        $this->messageManager = $messageManager;
        $this->cart = $cart;
        $this->storeManager = $storeManager;
        $this->config = $config;
        $this->evaluator = $evaluator;
        $this->logger = $logger;
        $this->messageResolver = $messageResolver;
        $this->escaper = $escaper;
    }

    /**
     * @param CouponPost $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterExecute(CouponPost $subject, $result)
    {
        try {
            $this->process();
        } catch (\Throwable $e) {
            // Never break the cart: on any error, fall back to the native behaviour.
            $this->logger->error('Furman_CouponMessage: ' . $e->getMessage(), ['exception' => $e]);
        }

        return $result;
    }

    private function process(): void
    {
        $store = $this->storeManager->getStore();
        $storeId = (int) $store->getId();

        if (!$this->config->isEnabled($storeId)) {
            return;
        }

        $couponCode = trim((string) $this->request->getParam('coupon_code'));
        $isRemove = (int) $this->request->getParam('remove') === 1;

        if ($couponCode === '' || $isRemove) {
            return;
        }

        // The code was applied correctly - do not interfere.
        $quote = $this->cart->getQuote();
        $applied = (string) $quote->getCouponCode();
        if ($applied !== '' && strcasecmp($applied, $couponCode) === 0) {
            return;
        }

        $websiteId = (int) $store->getWebsiteId();
        $customerGroupId = (int) $quote->getCustomerGroupId();
        $customerId = $quote->getCustomerId() ? (int) $quote->getCustomerId() : null;

        $status = $this->evaluator->evaluate($couponCode, $websiteId, $customerGroupId, $customerId);
        $message = $this->messageResolver->resolve($status, $storeId);
        $replaced = $message !== null && $this->removeNativeError($couponCode);

        if ($replaced) {
            $this->addMessage($message, $this->config->getMessageType($storeId));
        }

        if ($this->config->isLogEnabled($storeId)) {
            $this->logger->debug(sprintf(
                'code=%s store=%d website=%d customer=%s status=%s action=%s',
                str_replace(["\r", "\n"], '', $couponCode),
                $storeId,
                $websiteId,
                $customerId !== null ? (string) $customerId : 'guest',
                $status,
                $replaced ? 'replaced' : 'native'
            ));
        }
    }

    /**
     * Removes only Magento's native error for this code. Returns true if it was found.
     */
    private function removeNativeError(string $couponCode): bool
    {
        $native = (string) __('The coupon code "%1" is not valid.', $this->escaper->escapeHtml($couponCode));
        $messages = $this->messageManager->getMessages();

        $all = $messages->getItems();
        $keep = [];
        foreach ($all as $item) {
            if ($item->getType() !== MessageInterface::TYPE_ERROR || (string) $item->getText() !== $native) {
                $keep[] = $item;
            }
        }

        if (count($keep) === count($all)) {
            return false;
        }

        $messages->clear();

        foreach ($keep as $item) {
            // clear() keeps sticky messages, so adding them again would duplicate them.
            if (!$item->getIsSticky()) {
                $messages->addMessage($item);
            }
        }

        return true;
    }

    private function addMessage(string $message, string $type): void
    {
        switch ($type) {
            case MessageType::TYPE_ERROR:
                $this->messageManager->addErrorMessage($message);
                break;

            case MessageType::TYPE_WARNING:
                $this->messageManager->addWarningMessage($message);
                break;

            case MessageType::TYPE_SUCCESS:
                $this->messageManager->addSuccessMessage($message);
                break;

            case MessageType::TYPE_NOTICE:
            default:
                $this->messageManager->addNoticeMessage($message);
        }
    }
}
