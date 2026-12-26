<?php

declare(strict_types=1);

namespace Omnipay\Nano;

use Omnipay\Common\AbstractGateway;
use Omnipay\Common\Message\RequestInterface;
use Omnipay\Nano\Message\CompletePurchaseRequest;
use Omnipay\Nano\Message\PurchaseRequest;

/**
 * Nano (XNO) payments sent straight to the merchant's account.
 *
 * The gateway only reads from a Nano node: it holds no keys and never sends funds. purchase() returns the
 * `nano:` payment URI for the customer's wallet; completePurchase() asks the node for a matching block.
 *
 * @method RequestInterface authorize(array $options = [])
 * @method RequestInterface completeAuthorize(array $options = [])
 * @method RequestInterface capture(array $options = [])
 * @method RequestInterface refund(array $options = [])
 * @method RequestInterface fetchTransaction(array $options = [])
 * @method RequestInterface void(array $options = [])
 * @method RequestInterface createCard(array $options = [])
 * @method RequestInterface updateCard(array $options = [])
 * @method RequestInterface deleteCard(array $options = [])
 */
class Gateway extends AbstractGateway
{
    public function getName()
    {
        return 'Nano';
    }

    public function getDefaultParameters()
    {
        return [
            'account' => '',
            'rpcUrl' => '',
        ];
    }

    /** The merchant's nano_ account every payment is sent to. */
    public function getAccount()
    {
        return $this->getParameter('account');
    }

    public function setAccount($value)
    {
        return $this->setParameter('account', $value);
    }

    /** A Nano node's JSON RPC URL; completePurchase() reads from it. */
    public function getRpcUrl()
    {
        return $this->getParameter('rpcUrl');
    }

    public function setRpcUrl($value)
    {
        return $this->setParameter('rpcUrl', $value);
    }

    /** Where each block is recorded against the payment it confirmed (see BlockClaims). */
    public function getClaims()
    {
        return $this->getParameter('claims');
    }

    public function setClaims(BlockClaims $value)
    {
        return $this->setParameter('claims', $value);
    }

    public function purchase(array $options = [])
    {
        return $this->createRequest(PurchaseRequest::class, $options);
    }

    public function completePurchase(array $options = [])
    {
        return $this->createRequest(CompletePurchaseRequest::class, $options);
    }
}
