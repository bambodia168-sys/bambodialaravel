<?php

namespace App\Support\Mcp;

use App\Models\User;

final class OperationalContractTools
{
    public const READ='bambodia_contract_get';
    public function __construct(private readonly OperationalContractReader $reader) {}

    public static function definitions(User $owner,bool $mayRead): array
    {
        if(!OperationalContractReader::actor($owner,$mayRead))return [];
        return [[
            'name'=>self::READ,
            'description'=>'Inspect your participant-owned formal freelance contract, financial terms, bounded milestone metadata and lifecycle timestamps. Drafts client-only; no private contract text, contacts, submissions or payment actions. Draft version matches milestones_list.',
            'inputSchema'=>['type'=>'object','properties'=>[
                'contract_id'=>['type'=>'string','pattern'=>'^[1-9][0-9]{8}$'],
            ],'required'=>['contract_id'],'additionalProperties'=>false],
            'annotations'=>['readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true,'openWorldHint'=>false],
        ]];
    }

    public function call(string $name,array $args,User $owner,bool $mayRead): array
    {
        if($name!==self::READ)throw \Illuminate\Validation\ValidationException::withMessages(['name'=>'Unknown contract READ tool.']);
        return $this->reader->read($args,$owner,$mayRead);
    }
}
