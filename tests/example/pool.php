<?php

/**
 * A Monero pool for one connection, made with php-stratum, to test the example's StratumPool. It takes the stated result as
 * true; the test computes it again. Each line on standard input is a command, answered with a line of JSON.
 *
 *     php pool.php /path/to/php-stratum
 */

declare(strict_types=1);

use Belisoful\Stratum\Dialect\MoneroServerDialect;
use Belisoful\Stratum\ErrorCode;
use Belisoful\Stratum\Event\LoginRequested;
use Belisoful\Stratum\Event\ShareSubmitted;
use Belisoful\Stratum\ServerSession;
use Belisoful\Stratum\Work\Job;

\spl_autoload_register(function (string $class) use ($argv): void {
	require $argv[1] . '/src/' . \strtr(\substr($class, \strlen('Belisoful\\Stratum\\')), '\\', '/') . '.php';
});

$server = \stream_socket_server('tcp://127.0.0.1:0') ?: exit(1);
\stream_set_blocking(\STDIN, false);
echo \json_encode(['port' => (int) \substr((string) \strrchr((string) \stream_socket_get_name($server, false), ':'), 1)]), "\n";
$number = 1;
$job = function () use (&$number): Job {
	return Job::fromFields([
		'job_id' => "pool $number", 'blob' => \str_repeat(\sprintf('%02x', $number), 39) . '00000000' . \str_repeat('07', 33),
		'target' => 'ffffff0f', 'seed_hash' => \str_repeat('5e', 32), 'algo' => 'rx/0', 'height' => 1,
	]);
};
$seen = ['logins' => [], 'shares' => []];
$stream = $session = null;
while (!\feof(\STDIN)) {
	$read = \array_filter([$server, \STDIN, $stream]);
	$none = null;
	\stream_select($read, $none, $none, 1);
	$now = \hrtime(true) / 1e9;
	if (\in_array($server, $read, true)) {
		$stream = \stream_socket_accept($server);
		\stream_set_blocking($stream, false);
		$session = new ServerSession(new MoneroServerDialect());
		$session->start($now);
	}
	if ($stream !== null && $session !== null) {
		foreach ($session->feed((string) \fread($stream, 65536), $now) as $event) {
			if ($event instanceof LoginRequested) {
				$seen['logins'][] = $event->credentials->login;
				$session->accept($job());
			} elseif ($event instanceof ShareSubmitted) {
				$isRight = $event->job?->target->isMetBy($event->share->result);
				$seen['shares'][] = [
					'job' => $event->share->jobId, 'nonce' => $event->share->nonce, 'result' => $event->share->result,
					'blob' => $event->job?->blob, 'seed' => $event->job?->seedHash, 'right' => $isRight,
				];
				$session->answer($event->number, $isRight ? null : ErrorCode::LowDifficulty->toError());
			}
		}
	}
	$command = \fgets(\STDIN);
	if ($command !== false) {
		if (\trim($command) === 'job') {
			$number++;
			$session?->sendJob($job());
		} elseif (\trim($command) === 'cut' && $stream !== null) {
			\fclose($stream);
			$stream = $session = null;
		}
		echo \json_encode($seen), "\n";
	}
	if ($stream !== null && $session !== null) {
		\fwrite($stream, $session->takeOutput());
	}
}
