<?php

namespace App\Support\Mcp;

use App\Models\User;

final class OperationalInvoicePdfStatusTools
{
    public const READ='bambodia_invoice_pdf_status';
    public function __construct(private readonly OperationalInvoicePdfStatusReader $reader) {}

    public static function definitions(User $owner,bool $mayRead): array
    {
        if(!OperationalInvoicePdfStatusReader::actor($owner,$mayRead))return [];
        return [[
            'name'=>self::READ,
            'description'=>'Inspect authorized sealed invoice PDF generation metadata and bounded retry status. Current document by default; issuer-only historical original after void. No document content, file verification, rendering, recovery or delivery.',
            'inputSchema'=>['type'=>'object','properties'=>[
                'invoice_id'=>['type'=>'string','format'=>'uuid','pattern'=>OperationalInvoicePdfStatusReader::UUID],
                'kind'=>['type'=>'string','enum'=>OperationalInvoicePdfStatusReader::KINDS,'default'=>'current'],
            ],'required'=>['invoice_id'],'additionalProperties'=>false],
            'annotations'=>['readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true,'openWorldHint'=>false],
        ]];
    }

    public function call(string $name,array $args,User $owner,bool $mayRead): array
    {
        if($name!==self::READ)throw \Illuminate\Validation\ValidationException::withMessages(['name'=>'Unknown invoice PDF status tool.']);
        return $this->reader->read($args,$owner,$mayRead);
    }
}
