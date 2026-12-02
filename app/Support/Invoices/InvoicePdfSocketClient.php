<?php

declare(strict_types=1);

namespace App\Support\Invoices;

use RuntimeException;

/** Isolated bridge candidate; not wired into Laravel or the active worker. */
final class InvoicePdfSocketClient
{
    private const MAX_INPUT = 16384;
    private const MAX_OUTPUT = 2097152;
    private const DEADLINE_NS = 22000000000;

    // The path is operator-provided during synthetic integration only.
    // Production composition must use a fixed, trusted socket path.
    public function __construct(private readonly string $socketPath)
    {
        if (!preg_match('#^/run/bambodia-invoice-renderer(?:-[a-zA-Z0-9]+)?/ipc/render\.sock$#D', $socketPath)) {
            throw new RuntimeException('Invalid rendering endpoint.');
        }
    }

    private function wait($stream, bool $write, int $deadline): void
    {
        $left = $deadline - hrtime(true);
        if ($left <= 0) {
            throw new RuntimeException('Rendering timeout.');
        }
        $r = $write ? [] : [$stream];
        $w = $write ? [$stream] : [];
        $e = [];
        $n = @stream_select($r, $w, $e, intdiv($left, 1000000000), intdiv($left % 1000000000, 1000));
        if ($n !== 1) {
            throw new RuntimeException('Rendering transport unavailable.');
        }
    }

    private function readExact($stream, int $n, int $deadline): string
    {
        $bytes = '';
        while (strlen($bytes) < $n) {
            $this->wait($stream, false, $deadline);
            $part = @fread($stream, min(65536, $n - strlen($bytes)));
            if ($part === false || $part === '') {
                throw new RuntimeException('Incomplete rendering response.');
            }
            $bytes .= $part;
        }
        return $bytes;
    }

    public function render(array $snapshot): string
    {
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::MAX_INPUT) {
            throw new RuntimeException('Rendering input exceeds limit.');
        }
        $deadline = hrtime(true) + self::DEADLINE_NS;
        $stream = @stream_socket_client('unix://'.$this->socketPath, $errno, $error, 2);
        if ($stream === false) {
            throw new RuntimeException('Rendering transport unavailable.');
        }
        try {
            if (!stream_set_blocking($stream, false)) {
                throw new RuntimeException('Rendering transport unavailable.');
            }
            $frame = pack('N', strlen($json)).$json;
            $offset = 0;
            while ($offset < strlen($frame)) {
                $this->wait($stream, true, $deadline);
                $n = @fwrite($stream, substr($frame, $offset));
                if ($n === false || $n === 0) {
                    throw new RuntimeException('Rendering request incomplete.');
                }
                $offset += $n;
            }
            if (!stream_socket_shutdown($stream, STREAM_SHUT_WR)) {
                throw new RuntimeException('Rendering request incomplete.');
            }
            $header = $this->readExact($stream, 5, $deadline);
            $size = unpack('Nsize', substr($header, 1))['size'];
            if ($header[0] !== "\0" || $size < 8 || $size > self::MAX_OUTPUT) {
                throw new RuntimeException('Rendering rejected.');
            }
            $pdf = $this->readExact($stream, $size, $deadline);
            if (!str_starts_with($pdf, '%PDF-1.4')) {
                throw new RuntimeException('Invalid rendering response.');
            }
            return $pdf;
        } finally {
            fclose($stream);
        }
    }
}
