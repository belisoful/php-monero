<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Browser;

use Belisoful\Monero\Browser\MemoryTicketLedger;
use Belisoful\Monero\Browser\Ticket;
use Belisoful\Monero\Browser\TicketSigner;
use Belisoful\Monero\Exception\TicketException;
use Belisoful\Monero\Test\Unit\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TicketTest extends TestCase
{
	private const ID = '0123456789abcdef0123456789abcdef';

	public function testIsReadAsItWasIssued(): void
	{
		$signer = Fixtures::signer();
		$text = $signer->issue(Fixtures::SITE, 1000, 'account-reference', 30, 600);
		$ticket = $signer->read($text, 1029);
		self::assertSame([Fixtures::SITE, 1030, 'account-reference', 600], [$ticket->site, $ticket->expires, $ticket->account, $ticket->seconds]);
		self::assertNotSame($ticket->id, $signer->read($signer->issue(Fixtures::SITE, 1000), 1000)->id);
		self::assertNull($signer->read($signer->issue(Fixtures::SITE, 1000), 1000)->account);
		self::assertMatchesRegularExpression('/\A[\w.-]+\z/', $text);
	}

	public function testExpires(): void
	{
		$this->expectException(TicketException::class);
		$this->expectExceptionMessage('expired');
		Fixtures::signer()->read(Fixtures::signer()->issue(Fixtures::SITE, 1000, null, 30), 1030);
	}

	/** Not one character can be changed, and none added or removed. */
	public function testAnyChangeIsNoticed(): void
	{
		$signer = Fixtures::signer();
		$text = $signer->issue(Fixtures::SITE, 1000);
		$passed = [];
		$changed = [$text . 'A', \substr($text, 1), \substr($text, 0, -1), 'A' . $text, '.', '', "$text\n", "$text=", \str_repeat('A', 2000) . $text];
		for ($i = 0; $i < \strlen($text); $i++) {
			$other = $text;
			$other[$i] = $other[$i] === 'A' ? 'B' : 'A';
			$changed[] = $other;
		}
		foreach ($changed as $other) {
			try {
				$signer->read($other, 1000);
				$passed[] = $other;
			} catch (TicketException) {
			}
		}
		self::assertSame([], $passed);
	}

	public function testTheSecretCanBeChanged(): void
	{
		$old = \str_repeat('o', 32);
		$new = \str_repeat('n', 32);
		$text = (new TicketSigner($old))->issue(Fixtures::SITE, 1000);
		self::assertSame(Fixtures::SITE, (new TicketSigner($new, [$old]))->read($text, 1000)->site);
		$this->expectException(TicketException::class);
		(new TicketSigner($new))->read($text, 1000);
	}

	#[DataProvider('provideMalformed')]
	public function testRefuses(\Closure $make): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$make();
	}

	/** @return iterable<string, array{\Closure}> */
	public static function provideMalformed(): iterable
	{
		yield 'a short secret' => [fn () => new TicketSigner(\str_repeat('s', 31))];
		yield 'a short former secret' => [fn () => new TicketSigner(\str_repeat('s', 32), ['short'])];
		yield 'no lifetime' => [fn () => Fixtures::signer()->issue(Fixtures::SITE, 1000, null, 0)];
		yield 'an id' => [fn () => new Ticket('1', Fixtures::SITE, 1)];
		yield 'a site with a path' => [fn () => new Ticket(self::ID, 'https://example.com/', 1)];
		yield 'a site in upper case' => [fn () => new Ticket(self::ID, 'https://Example.com', 1)];
		yield 'a site that is none' => [fn () => new Ticket(self::ID, 'null', 1)];
		yield 'an email address as account' => [fn () => new Ticket(self::ID, Fixtures::SITE, 1, 'someone@example.com')];
		yield 'a user number as account' => [fn () => new Ticket(self::ID, Fixtures::SITE, 1, '42')];
		yield 'no time' => [fn () => new Ticket(self::ID, Fixtures::SITE, 1, null, 0)];
	}

	public function testTheLedgerLetsATicketPassOnce(): void
	{
		$ledger = new MemoryTicketLedger();
		$first = new Ticket(self::ID, Fixtures::SITE, 1300);
		$second = new Ticket(\strrev(self::ID), Fixtures::SITE, 1030);
		self::assertSame([true, true, false], [$ledger->spend($first, 1000), $ledger->spend($second, 1000), $ledger->spend($first, 1000)]);
		// The clearing forgets the one that has expired and not the other.
		self::assertSame([false, true], [$ledger->spend($first, 1100), $ledger->spend($second, 1100)]);
	}
}
