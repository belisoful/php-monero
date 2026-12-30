<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Browser;

use Belisoful\Monero\Browser\CloseReason;
use Belisoful\Monero\Browser\Message\Error;
use Belisoful\Monero\Browser\Message\Hello;
use Belisoful\Monero\Browser\Message\Message;
use Belisoful\Monero\Browser\Message\Pause;
use Belisoful\Monero\Browser\Message\Result;
use Belisoful\Monero\Browser\PauseReason;
use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Monero\Exception\ProtocolException;
use Belisoful\Monero\Test\Unit\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageTest extends TestCase
{
	/** The text is what the browser's side sends and reads, so it is spelled out here. */
	#[DataProvider('provideMessages')]
	public function testIsWrittenAndRead(Message $message, string $json): void
	{
		self::assertSame($json, $message->toJson());
		self::assertEquals($message, Message::fromJson($json));
	}

	/** @return iterable<string, array{Message, string}> */
	public static function provideMessages(): iterable
	{
		$hash = \str_repeat('00', 32);
		yield 'hello' => [new Hello(1, 'abc.def'), '{"type":"hello","version":1,"ticket":"abc.def"}'];
		yield 'job' => [Fixtures::job(), '{"type":"job","id":"a","algo":"rx/0","blob":"' . \str_repeat('01', 76) . '","target":"ffff0000","seed":"'
			. \str_repeat('ab', 32) . '","nonceStart":117440512,"nonceEnd":134217728}'];
		yield 'share' => [Fixtures::share(5), '{"type":"share","job":"a","nonce":117440517,"result":"' . $hash . '","hash":"' . $hash . '"}'];
		yield 'result' => [new Result('a', 5, ShareOutcome::Stale), '{"type":"result","job":"a","nonce":5,"outcome":"stale"}'];
		yield 'pause' => [new Pause(PauseReason::NoPool), '{"type":"pause","reason":"no-pool"}'];
		yield 'error' => [new Error(CloseReason::Shares), '{"type":"error","reason":"shares"}'];
	}

	public function testTheNonceForThePoolHasTheLowestByteFirst(): void
	{
		self::assertSame('05000007', Fixtures::share(5)->getNonceHex());
	}

	#[DataProvider('provideMalformed')]
	public function testRefuses(string $json): void
	{
		$this->expectException(ProtocolException::class);
		Message::fromJson($json);
	}

	/** @return iterable<string, array{string}> */
	public static function provideMalformed(): iterable
	{
		yield 'nothing' => [''];
		yield 'no JSON' => ['{"type":"hello"'];
		yield 'a number' => ['1'];
		yield 'a list' => ['["hello",1,"a"]'];
		yield 'no type' => ['{"version":1,"ticket":"a"}'];
		yield 'an unknown type' => ['{"type":"login"}'];
		yield 'a type that is no text' => ['{"type":{"a":1}}'];
		yield 'a missing field' => ['{"type":"hello","version":1}'];
		yield 'one more field' => ['{"type":"hello","version":1,"ticket":"a","wallet":"b"}'];
		yield 'another field' => ['{"type":"hello","version":1,"wallet":"b"}'];
		yield 'a number as text' => ['{"type":"hello","version":"1","ticket":"a"}'];
		yield 'a number with a fraction' => ['{"type":"hello","version":1.0,"ticket":"a"}'];
		yield 'nested' => ['{"type":"hello","version":1,"ticket":["a"]}'];
		yield 'an empty ticket' => ['{"type":"hello","version":1,"ticket":""}'];
		yield 'a long ticket' => ['{"type":"hello","version":1,"ticket":"' . \str_repeat('a', 1025) . '"}'];
		yield 'too long' => ['{"type":"hello","version":1,"ticket":"a"' . \str_repeat(' ', 4096) . '}'];
		yield 'an unknown outcome' => ['{"type":"result","job":"a","nonce":5,"outcome":"?"}'];
		yield 'an unknown pause' => ['{"type":"pause","reason":"?"}'];
		yield 'an unknown error' => ['{"type":"error","reason":"?"}'];
		$hash = \str_repeat('00', 32);
		$share = fn (string $job, string $nonce, string $result, string $second): array
			=> ['{"type":"share","job":' . $job . ',"nonce":' . $nonce . ',"result":"' . $result . '","hash":"' . $second . '"}'];
		yield 'a job id with a control character' => $share('"\n"', '1', $hash, $hash);
		yield 'a nonce below 0' => $share('"a"', '-1', $hash, $hash);
		yield 'a nonce of 5 bytes' => $share('"a"', '4294967296', $hash, $hash);
		yield 'a nonce past every integer' => $share('"a"', '99999999999999999999', $hash, $hash);
		yield 'a short result' => $share('"a"', '1', '00', $hash);
		yield 'a result in upper case' => $share('"a"', '1', \str_repeat('AA', 32), $hash);
		yield 'a malformed hash' => $share('"a"', '1', $hash, \str_repeat('zz', 32));
		foreach ([['"a"', '""'], ['rx/0', 'RX 0'], [\str_repeat('01', 76), '0101'], [\str_repeat('01', 76), \str_repeat('01', 513)], [\str_repeat('01', 76), \str_repeat('01', 76) . '0'],
			['ffff0000', '00000000'], [\str_repeat('ab', 32), 'ab'], ['134217728', '117440512'], ['134217728', '4294967297'], ['117440512', '-1']] as $i => [$from, $to]) {
			yield "a job, case $i" => [\str_replace($from, $to, Fixtures::job()->toJson())];
		}
	}

	/** Slot 255 ends where the nonces do. */
	public function testTheLastSlotIsAllowed(): void
	{
		self::assertSame(1 << 32, Fixtures::job(start: 255 << 24)->nonceEnd);
	}
}
