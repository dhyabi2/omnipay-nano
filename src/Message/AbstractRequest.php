<?php

declare(strict_types=1);

namespace Omnipay\Nano\Message;

use Money\Currencies\CurrencyList;
use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Message\AbstractRequest as BaseAbstractRequest;
use Omnipay\Nano\BlockClaims;
use Omnipay\Nano\NanoAddress;

abstract class AbstractRequest extends BaseAbstractRequest
{
    public const CURRENCY = 'XNO';

    /** 1 XNO = 10^30 raw, the unit Nano accounts hold. */
    public const RAW_DECIMALS = 30;

    public const MAX_RAW = '340282366920938463463374607431768211455';

    public function getAccount()
    {
        return $this->getParameter('account');
    }

    public function setAccount($value)
    {
        return $this->setParameter('account', $value);
    }

    public function getRpcUrl()
    {
        return $this->getParameter('rpcUrl');
    }

    public function setRpcUrl($value)
    {
        return $this->setParameter('rpcUrl', $value);
    }

    public function getClaims()
    {
        return $this->getParameter('claims');
    }

    public function setClaims(BlockClaims $value)
    {
        return $this->setParameter('claims', $value);
    }

    /**
     * XNO is not an ISO 4217 currency. It is declared here with 30 decimals, so an amount maps exactly to raw:
     * '1.5' is 1500000000000000000000000000000 raw.
     */
    protected function getCurrencies()
    {
        return new CurrencyList([self::CURRENCY => self::RAW_DECIMALS]);
    }

    /**
     * The merchant's account, checked including its Blake2b checksum.
     *
     * @throws InvalidRequestException
     */
    protected function validAccount(): string
    {
        $account = (string) $this->getAccount();

        if (!NanoAddress::isValid($account)) {
            throw new InvalidRequestException('The account parameter must be a valid nano_ address.');
        }

        return 'xrb_' === substr($account, 0, 4) ? 'nano_' . substr($account, 4) : $account;
    }

    /**
     * The amount in raw, as a decimal string.
     *
     * @throws InvalidRequestException
     */
    protected function amountRaw(): string
    {
        $this->validate('amount', 'currency');

        if (self::CURRENCY !== strtoupper((string) $this->getCurrency())) {
            throw new InvalidRequestException('The Nano gateway takes payments in XNO only.');
        }

        // getAmountInteger() casts to int, which cannot hold most raw amounts, so the decimal string is read
        // instead: with 30 decimals, dropping the point leaves raw.
        $amount = (string) $this->getAmount();

        if (1 !== preg_match('/^[0-9]+(?:\\.[0-9]{30})?$/D', $amount)) {
            throw new InvalidRequestException('A Nano payment needs a positive amount.');
        }

        $raw = ltrim(str_replace('.', '', $amount), '0');

        if ('' === $raw) {
            throw new InvalidRequestException('A Nano payment needs an amount above zero.');
        }

        if (self::compareRaw($raw, self::MAX_RAW) > 0) {
            throw new InvalidRequestException('The amount is more than a Nano account can hold (2^128 - 1 raw).');
        }

        return $raw;
    }

    /** Compares two non-negative decimal integers, like the spaceship operator. */
    public static function compareRaw(string $left, string $right): int
    {
        $left = ltrim($left, '0');
        $right = ltrim($right, '0');

        return (strlen($left) <=> strlen($right)) ?: (strcmp($left, $right) <=> 0);
    }
}
