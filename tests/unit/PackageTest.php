<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit;

use PHPUnit\Framework\TestCase;

final class PackageTest extends TestCase
{
	/** The library is for every framework, so it knows none. */
	public function testNoFrameworkIsNamed(): void
	{
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS));
		$found = [];
		$count = 0;
		foreach ($files as $file) {
			$count++;
			if (\stripos((string) \file_get_contents((string) $file), 'prado') !== false) {
				$found[] = (string) $file;
			}
		}
		self::assertSame([], $found);
		self::assertGreaterThan(20, $count);
	}
}
