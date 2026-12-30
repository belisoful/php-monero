<?php

/**
 * Address class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero;

use Belisoful\Monero\Crypto\Base58;
use Belisoful\Monero\Crypto\Keccak256;
use Belisoful\Monero\Exception\InvalidAddressException;

/**
 * A Monero address whose form and checksum are right. That catches a mistyped one. It does not
 * tell whether anyone holds its keys, nor whether they are points on the curve.
 *
 * @since 0.1.0
 */
final readonly class Address
{
	/** The first byte of an address, by network and type. */
	private const PREFIXES = [
		18 => [Network::Mainnet, AddressType::Standard],
		19 => [Network::Mainnet, AddressType::Integrated],
		42 => [Network::Mainnet, AddressType::Subaddress],
		24 => [Network::Stagenet, AddressType::Standard],
		25 => [Network::Stagenet, AddressType::Integrated],
		36 => [Network::Stagenet, AddressType::Subaddress],
		53 => [Network::Testnet, AddressType::Standard],
		54 => [Network::Testnet, AddressType::Integrated],
		63 => [Network::Testnet, AddressType::Subaddress],
	];

	/**
	 * @param string $text The address.
	 * @param Network $network Its network. {@see Network::Mainnet} for regtest as well.
	 * @param AddressType $type Its type.
	 * @param ?string $paymentId The payment id of an integrated address, 16 hexadecimal digits.
	 */
	private function __construct(
		public string $text,
		public Network $network,
		public AddressType $type,
		public ?string $paymentId,
	) {
	}

	/**
	 * Reads an address.
	 * @param string $text The address.
	 * @throws InvalidAddressException When it is not one.
	 * @return self The address.
	 */
	public static function parse(string $text): self
	{
		$length = \strlen($text);
		$bytes = $length === 95 || $length === 106 ? Base58::decode($text) : null;
		if ($bytes === null) {
			throw new InvalidAddressException('An address has 95 or 106 characters of Base58.');
		}
		$content = \substr($bytes, 0, -4);
		if (!\hash_equals(\substr(Keccak256::hash($content), 0, 4), \substr($bytes, -4))) {
			throw new InvalidAddressException('The checksum of the address is wrong. Is it mistyped?');
		}
		[$network, $type] = self::PREFIXES[\ord($bytes[0])]
			?? throw new InvalidAddressException('The address belongs to no network of Monero.');
		if (($type === AddressType::Integrated) !== ($length === 106)) {
			throw new InvalidAddressException('The length of the address does not fit its type.');
		}
		return new self($text, $network, $type, $type === AddressType::Integrated ? \bin2hex(\substr($content, 65)) : null);
	}

	/**
	 * Tells whether the address can be used on a network.
	 * @param Network $network The network.
	 * @return bool Whether it can.
	 */
	public function isFor(Network $network): bool
	{
		return $this->network === ($network === Network::Regtest ? Network::Mainnet : $network);
	}

	/**
	 * Answers the address.
	 * @return string The text.
	 */
	public function __toString(): string
	{
		return $this->text;
	}
}
