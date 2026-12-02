<?php

namespace App\Support\Invoices;

use RuntimeException;
use Symfony\Component\Process\Process;

final class MultilingualInvoicePdfRenderer
{
    public const VERSION='invoice-v2';
    public const MAX_BYTES=2097152;

    // Dedicated worker composition explicitly supplies the approved socket client.
    // Existing direct renderer remains available for the established isolated CI.
    public function __construct(private readonly ?InvoicePdfSocketClient $socket = null) {}

    public function render(array $snapshot): string
    {
        if ($this->socket !== null) {
            return $this->socket->render($snapshot);
        }
        if (app()->environment('production')) {
            throw new RuntimeException('Isolated rendering transport required.');
        }
        // No database, credentials, URL, path or command supplied by the snapshot.
        $json=json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(strlen($json)>16384)throw new RuntimeException('Invoice rendering input exceeds limit.');
        $process=new Process(['/usr/bin/env','-i','LANG=C.UTF-8','LC_ALL=C.UTF-8','TZ=UTC',
            '/usr/bin/python3','-I',base_path('support/invoice-pdf-v2/render.py')],base_path());
        $process->setInput($json);
        $process->setTimeout(20);
        $process->run();
        if(!$process->isSuccessful())throw new RuntimeException('Multilingual PDF rendering rejected.');
        $bytes=$process->getOutput();
        if(strlen($bytes)>self::MAX_BYTES||!str_starts_with($bytes,'%PDF-1.4'))throw new RuntimeException('Invalid multilingual PDF artifact.');
        return $bytes;
    }
}
