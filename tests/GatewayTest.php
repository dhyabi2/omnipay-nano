<?php

declare(strict_types=1);

namespace Omnipay\Nano\Tests;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Exception\InvalidResponseException;
use Omnipay\Nano\Gateway;
use Omnipay\Nano\InMemoryBlockClaims;
use Omnipay\Tests\GatewayTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class GatewayTest extends GatewayTestCase
{
    public const ACCOUNT = 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3';

    /** @var Gateway */
    protected $gateway;

    private InMemoryBlockClaims $claims;

    public function setUp(): void
    {
        parent::setUp();

        $this->claims = new InMemoryBlockClaims();
        $this->gateway = new Gateway($this->getHttpClient(), $this->getHttpRequest());
        $this->gateway->setAccount(self::ACCOUNT);
        $this->gateway->setRpcUrl('https://node.example/rpc');
        $this->gateway->setClaims($this->claims);
    }

    public function testPurchaseReturnsTheUriAndStaysPending(): void
    {
        $response = $this->gateway->purchase(['amount' => '1.5', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();

        $this->assertFalse($response->isSuccessful());
        $this->assertTrue($response->isPending());
        $this->assertFalse($response->isRedirect());
        $this->assertSame('1500000000000000000000000000000', $response->getAmountRaw());
        $this->assertSame('nano:' . self::ACCOUNT . '?amount=1500000000000000000000000000000', $response->getNanoUri());
        $this->assertSame('order-1', $response->getTransactionId());
        $this->assertCount(0, $this->getMockClient()->getRequests(), 'purchase() must not call the node');
    }

    public function testOneRawIsExact(): void
    {
        $response = $this->gateway->purchase(['amount' => '0.000000000000000000000000000001', 'currency' => 'xno'])->send();

        $this->assertSame('1', $response->getAmountRaw());
    }

    public function testTheLargestBalanceIsAcceptedAndOneRawMoreIsNot(): void
    {
        $response = $this->gateway->purchase(['amount' => '340282366.920938463463374607431768211455', 'currency' => 'XNO'])->send();
        $this->assertSame('340282366920938463463374607431768211455', $response->getAmountRaw());

        $this->expectException(InvalidRequestException::class);
        $this->gateway->purchase(['amount' => '340282366.920938463463374607431768211456', 'currency' => 'XNO'])->send();
    }

    #[DataProvider('refusedAmounts')]
    public function testRefusedAmounts(string $amount, string $currency): void
    {
        $this->expectException(InvalidRequestException::class);
        $this->gateway->purchase(['amount' => $amount, 'currency' => $currency])->send();
    }

    public static function refusedAmounts(): iterable
    {
        yield 'another currency' => ['1.00', 'USD'];
        yield 'zero' => ['0', 'XNO'];
        yield 'negative' => ['-1', 'XNO'];
        yield 'finer than one raw' => ['0.0000000000000000000000000000001', 'XNO'];
    }

    public function testAnAccountWithABadChecksumIsRefused(): void
    {
        $this->gateway->setAccount('nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr4');

        $this->expectException(InvalidRequestException::class);
        $this->gateway->purchase(['amount' => '1', 'currency' => 'XNO'])->send();
    }

    public function testAnXrbAccountIsWrittenAsNano(): void
    {
        $this->gateway->setAccount('xrb_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3');

        $response = $this->gateway->purchase(['amount' => '1', 'currency' => 'XNO'])->send();
        $this->assertSame(self::ACCOUNT, $response->getAccount());
    }

    public function testCompletePurchaseTakesABlockOfExactlyTheAmount(): void
    {
        $this->setMockHttpResponse('ReceivableFound.txt');

        $response = $this->gateway->completePurchase(['amount' => '1.5', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();

        $this->assertTrue($response->isSuccessful());
        $this->assertFalse($response->isPending());
        $this->assertSame(str_repeat('B', 64), $response->getTransactionReference());
        $this->assertSame('1500000000000000000000000000000', $response->getBlockAmountRaw());

        $request = $this->getMockClient()->getRequests()[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://node.example/rpc', (string) $request->getUri());
        $this->assertSame(
            ['action' => 'receivable', 'account' => self::ACCOUNT, 'threshold' => '1500000000000000000000000000000', 'include_only_confirmed' => 'true'],
            json_decode((string) $request->getBody(), true)
        );
    }

    public function testOneBlockNeverPaysTwoPayments(): void
    {
        $this->setMockHttpResponse(['ReceivableFound.txt', 'ReceivableFound.txt', 'ReceivableFound.txt']);

        $first = $this->gateway->completePurchase(['amount' => '1.5', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();
        $second = $this->gateway->completePurchase(['amount' => '1.5', 'currency' => 'XNO', 'transactionId' => 'order-2'])->send();
        $again = $this->gateway->completePurchase(['amount' => '1.5', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();

        $this->assertSame(str_repeat('B', 64), $first->getTransactionReference());
        // order-2 gets the other 1.5 XNO block, never order-1's, and never the larger A or D.
        $this->assertSame(str_repeat('C', 64), $second->getTransactionReference());
        // Asking again for order-1 finds its own block.
        $this->assertSame(str_repeat('B', 64), $again->getTransactionReference());
    }

    public function testNoBlockLeavesThePaymentPending(): void
    {
        $this->setMockHttpResponse('ReceivableEmpty.txt');

        $response = $this->gateway->completePurchase(['amount' => '1', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();

        $this->assertFalse($response->isSuccessful());
        $this->assertTrue($response->isPending());
        $this->assertNull($response->getTransactionReference());
    }

    public function testAnUnpaidCheaperOrderNeverTakesALargerPayment(): void
    {
        // The node holds one 2 XNO block, paid for someone else's 2 XNO order.
        $this->setMockHttpResponse(['ReceivableLarger.txt', 'ReceivableLarger.txt']);

        $cheap = $this->gateway->completePurchase(['amount' => '1.5', 'currency' => 'XNO', 'transactionId' => 'cheap'])->send();
        $theirs = $this->gateway->completePurchase(['amount' => '2', 'currency' => 'XNO', 'transactionId' => 'theirs'])->send();

        $this->assertTrue($cheap->isPending());
        $this->assertSame(str_repeat('A', 64), $theirs->getTransactionReference());
    }

    public function testAnOverpaymentStaysPending(): void
    {
        $this->setMockHttpResponse('ReceivableFound.txt');

        // Only D carries 1.500000000000000000000000000001 XNO; B and C carry 1.5 and must not count.
        $response = $this->gateway->completePurchase(['amount' => '1.4', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();

        $this->assertTrue($response->isPending());
    }

    #[DataProvider('failingNodes')]
    public function testANodeFailureIsAnError(string $mock): void
    {
        $this->setMockHttpResponse($mock);

        $this->expectException(InvalidResponseException::class);
        $this->gateway->completePurchase(['amount' => '1', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();
    }

    public static function failingNodes(): iterable
    {
        yield 'node error' => ['ReceivableError.txt'];
        yield 'HTTP 500' => ['Http500.txt'];
    }

    public function testCompletePurchaseNeedsAClaimsStoreAndATransactionId(): void
    {
        $gateway = new Gateway($this->getHttpClient(), $this->getHttpRequest());
        $gateway->setAccount(self::ACCOUNT);
        $gateway->setRpcUrl('https://node.example/rpc');

        try {
            $gateway->completePurchase(['amount' => '1', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();
            $this->fail('no claims store');
        } catch (InvalidRequestException $e) {
            $this->assertStringContainsString('claims', $e->getMessage());
        }

        $this->expectException(InvalidRequestException::class);
        $this->gateway->completePurchase(['amount' => '1', 'currency' => 'XNO'])->send();
    }
}
