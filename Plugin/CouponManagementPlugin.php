<?php
/**
 * Furman_CouponMessage
 *
 * Replaces Magento's "invalid coupon code" error in REST and GraphQL.
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Plugin;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\CouponManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Furman\CouponMessage\Logger\Logger;
use Furman\CouponMessage\Model\Config;
use Furman\CouponMessage\Model\CouponEvaluator;
use Furman\CouponMessage\Model\MessageResolver;

class CouponManagementPlugin
{
    /**
     * Untranslated text of core's error for a code that does not exist or cannot be applied.
     * Only this exception is replaced; other NoSuchEntityExceptions pass through unchanged.
     */
    private const CORE_INVALID_CODE_MESSAGE = "The coupon code isn't valid. Verify the code and try again.";

    /**
     * @var CartRepositoryInterface
     */
    private $cartRepository;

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
     * @var MessageResolver
     */
    private $messageResolver;

    /**
     * @var Logger
     */
    private $logger;

    public function __construct(
        CartRepositoryInterface $cartRepository,
        StoreManagerInterface $storeManager,
        Config $config,
        CouponEvaluator $evaluator,
        MessageResolver $messageResolver,
        Logger $logger
    ) {
        $this->cartRepository = $cartRepository;
        $this->storeManager = $storeManager;
        $this->config = $config;
        $this->evaluator = $evaluator;
        $this->messageResolver = $messageResolver;
        $this->logger = $logger;
    }

    /**
     * @param CouponManagementInterface $subject
     * @param callable $proceed
     * @param mixed $cartId
     * @param mixed $couponCode
     * @return mixed
     * @throws NoSuchEntityException
     */
    public function aroundSet(CouponManagementInterface $subject, callable $proceed, $cartId, $couponCode)
    {
        try {
            return $proceed($cartId, $couponCode);
        } catch (NoSuchEntityException $e) {
            if ($e->getRawMessage() !== self::CORE_INVALID_CODE_MESSAGE) {
                throw $e;
            }

            try {
                $quote = $this->cartRepository->getActive($cartId);
            } catch (NoSuchEntityException $cartError) {
                // Missing or inactive cart: nothing to evaluate, nothing is logged.
                throw $e;
            } catch (\Throwable $error) {
                $this->logger->error('Furman_CouponMessage: ' . $error->getMessage(), ['exception' => $error]);
                throw $e;
            }

            try {
                $message = $this->findMessage($quote, trim((string) $couponCode));
            } catch (\Throwable $error) {
                $this->logger->error('Furman_CouponMessage: ' . $error->getMessage(), ['exception' => $error]);
                throw $e;
            }

            if ($message === null) {
                throw $e;
            }

            throw new NoSuchEntityException(new Phrase($message), $e);
        }
    }

    private function findMessage(Quote $quote, string $couponCode): ?string
    {
        $storeId = (int) $quote->getStoreId();

        if (!$quote->getItemsCount() || !$storeId || !$this->config->isEnabled($storeId)) {
            return null;
        }

        $websiteId = (int) $this->storeManager->getStore($storeId)->getWebsiteId();
        $customerGroupId = (int) $quote->getCustomerGroupId();
        $customerId = $quote->getCustomerId() ? (int) $quote->getCustomerId() : null;

        $status = $this->evaluator->evaluate($couponCode, $websiteId, $customerGroupId, $customerId);
        $message = $this->messageResolver->resolve($status, $storeId);

        if ($this->config->isLogEnabled($storeId)) {
            $this->logger->debug(sprintf(
                'code=%s store=%d website=%d customer=%s status=%s action=%s',
                str_replace(["\r", "\n"], '', $couponCode),
                $storeId,
                $websiteId,
                $customerId !== null ? (string) $customerId : 'guest',
                $status,
                $message !== null ? 'replaced' : 'native'
            ));
        }

        return $message;
    }
}
