<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Browser;

use Belisoful\Monero\Browser\HeaderPolicy;
use Belisoful\Monero\Browser\MinerConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MinerConfigTest extends TestCase
{
	private const GATEWAY = 'wss://gateway.example.com/';

	/** @param array<string, mixed> $options */
	private function config(array $options = []): MinerConfig
	{
		return new MinerConfig(...$options + [
			'site' => 'Example Site', 'recipients' => ['Example Site' => 20, 'its miners' => 80], 'gatewayUrl' => self::GATEWAY, 'ticketUrl' => '/ticket',
		]);
	}

	/** The names are those of the options of `Miner` in js/src/Miner.js. */
	public function testGivesTheOptionsOfTheMiner(): void
	{
		self::assertSame([
			'site' => 'Example Site',
			'recipients' => [['name' => 'Example Site', 'percent' => 20], ['name' => 'its miners', 'percent' => 80]],
			'gatewayUrl' => self::GATEWAY,
			'ticketUrl' => '/ticket',
			'recorded' => false,
			'position' => 'bottom-right',
		], $this->config()->jsonSerialize());
		$all = $this->config(['maxThreads' => 4, 'maxLoad' => 50, 'isRecorded' => true, 'policyUrl' => '/privacy', 'position' => 'top-left', 'texts' => ['stop' => 'Halt'], 'lang' => 'de'])->jsonSerialize();
		self::assertSame(['threads' => 4, 'load' => 50], $all['maximum']);
		self::assertSame([true, '/privacy', 'top-left', ['stop' => 'Halt'], 'de'], [$all['recorded'], $all['policyUrl'], $all['position'], $all['texts'], $all['lang']]);
	}

	public function testCanStandInAPage(): void
	{
		$json = $this->config(['site' => '</script><b a=\'"&'])->toJson();
		self::assertSame(0, \preg_match("/[<>&']/", $json));
		self::assertSame('</script><b a=\'"&', \json_decode($json, true)['site']);
	}

	/** @param array<string, mixed> $options */
	#[DataProvider('provideMalformed')]
	public function testRefuses(array $options): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->config($options);
	}

	/** @return iterable<string, array{array<string, mixed>}> */
	public static function provideMalformed(): iterable
	{
		$address = '888tNkZrPN6JsEgekjMnABU4TBzc2Dt29EPAvkRxbANsAnjyPbb3iQ1YBRk1UXcdRsiKc9dhwMVgN5S9cQUiyoogDavup3H';
		yield 'no name' => [['site' => ' ']];
		yield 'nobody receives the money' => [['recipients' => []]];
		yield 'a part is not named' => [['recipients' => ['Example Site' => 20]]];
		yield 'a recipient without a name' => [['recipients' => ['' => 100]]];
		yield 'a recipient of nothing' => [['recipients' => ['a' => 100, 'b' => 0]]];
		yield 'no TLS' => [['gatewayUrl' => 'ws://gateway.example.com/']];
		yield 'a login in the address' => [['gatewayUrl' => 'wss://user:secret@example.com/']];
		yield 'a query' => [['gatewayUrl' => 'wss://example.com/?login=a']];
		yield 'a host that could end the header' => [['gatewayUrl' => 'wss://example.com;script-src *']];
		yield 'a ticket from another site' => [['ticketUrl' => '//example.org/ticket']];
		yield 'a ticket from another address' => [['ticketUrl' => 'https://example.org/ticket']];
		yield 'no cores' => [['maxThreads' => 0]];
		yield 'too much load' => [['maxLoad' => 101]];
		yield 'a script as policy' => [['policyUrl' => 'javascript:alert(1)']];
		yield 'an unknown position' => [['position' => 'nowhere']];
		yield 'an empty text' => [['texts' => ['cost' => '']]];
		yield 'a wallet as recipient' => [['recipients' => [$address => 100]]];
		yield 'a wallet in the path' => [['gatewayUrl' => "wss://example.com/$address"]];
		yield 'a wallet in a text' => [['texts' => ['what' => "It goes to $address."]]];
	}

	public function testAGatewayOnThisMachineNeedsNoTls(): void
	{
		$this->expectNotToPerformAssertions();
		foreach (['ws://localhost:8080/', 'ws://127.0.0.1:8080', 'ws://[::1]:8080/', 'ws://app.localhost/'] as $url) {
			$this->config(['gatewayUrl' => $url]);
		}
	}

	/** @return iterable<string, array{string, string}> */
	public static function providePolicies(): iterable
	{
		yield 'strict' => [
			"default-src 'none'; img-src *",
			"script-src 'self' 'wasm-unsafe-eval'; worker-src 'self'; connect-src 'self' wss://gateway.example.com:8443; default-src 'none'; img-src *",
		];
		yield 'what a directive falls back to is kept' => [
			"default-src 'self' https://cdn.example",
			"script-src 'self' https://cdn.example 'wasm-unsafe-eval'; worker-src 'self' https://cdn.example; "
				. "connect-src 'self' https://cdn.example wss://gateway.example.com:8443; default-src 'self' https://cdn.example",
		];
		yield 'only what is limited is changed' => ["img-src 'self'; ;", "img-src 'self'"];
		yield 'workers follow the scripts' => [
			"SCRIPT-SRC 'nonce-abc'",
			"script-src 'nonce-abc' 'self' 'wasm-unsafe-eval'; worker-src 'nonce-abc' 'self'",
		];
		yield 'the first of two counts' => ["connect-src 'none'; connect-src *", "connect-src 'self' wss://gateway.example.com:8443"];
		yield 'empty' => ['', ''];
	}

	#[DataProvider('providePolicies')]
	public function testAddsToAPolicy(string $given, string $expected): void
	{
		$policy = new HeaderPolicy('wss://gateway.example.com:8443/socket');
		self::assertSame($expected, $policy->addTo($given));
		self::assertSame($expected, $policy->addTo($expected));
	}

	public function testTwoPoliciesAreNotMixed(): void
	{
		self::assertSame('same-origin', HeaderPolicy::getIsolationHeaders()['Cross-Origin-Opener-Policy']);
		$this->expectException(\InvalidArgumentException::class);
		(new HeaderPolicy(self::GATEWAY))->addTo("default-src 'self', script-src 'none'");
	}
}
