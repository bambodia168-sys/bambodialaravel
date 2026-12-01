<?php

namespace App\Support\Mcp;

use App\Models\AuditEvent;
use App\Models\FreelanceContract;
use App\Models\User;
use App\Support\Contracts\DraftMilestoneService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Additive, independently gated draft milestone writes. Registry integration is separate. */
final class ContractMilestoneWriteTools
{
    public const UPDATE = 'bambodia_contract_milestone_update';
    public const DELETE = 'bambodia_contract_milestone_delete';
    public const TOOLS = [self::UPDATE, self::DELETE];

    private static function enabled(bool $writes): bool
    {
        return $writes && config('mcp.production_writes_enabled') === true
            && config('mcp_contract_drafts.milestone_writes_enabled') === true;
    }

    public static function definitions(bool $writes): array
    {
        if (! self::enabled($writes)) return [];
        $out = [];
        foreach (self::TOOLS as $name) {
            $properties = [
                'contract_id' => ['type'=>'string','pattern'=>'^[1-9][0-9]{8}$'],
                'milestone_id' => ['type'=>'integer','minimum'=>1],
                'expected_version' => ['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                'request_id' => ['type'=>'string','format'=>'uuid'],
                'confirm' => ['type'=>'boolean','const'=>true],
            ];
            if ($name === self::UPDATE) $properties += [
                'title'=>['type'=>'string','minLength'=>5,'maxLength'=>180],
                'description'=>['type'=>'string','minLength'=>30,'maxLength'=>4000],
                'amount'=>['type'=>'string','pattern'=>'^(0|[1-9][0-9]{0,9})(\\.[0-9]{1,2})?$'],
                'due_on'=>['type'=>['string','null'],'format'=>'date'],
            ];
            $out[] = [
                'name'=>$name,
                'description'=>($name === self::UPDATE
                    ? 'Replace the fields of a planned milestone on your private unsent draft contract.'
                    : 'Permanently remove a planned milestone on your private unsent draft contract.')
                    .' Read milestones_list, review the exact action with the user, then use its current version, a new request UUID and literal confirm=true. No offer or payment.',
                'inputSchema'=>['type'=>'object','properties'=>$properties,'required'=>array_keys($properties),'additionalProperties'=>false],
                'annotations'=>['readOnlyHint'=>false,'destructiveHint'=>$name===self::DELETE,'idempotentHint'=>true,'openWorldHint'=>false],
            ];
        }
        return $out;
    }

    public function call(string $name, array $args, User $owner, bool $mayRead, bool $mayWrite): array
    {
        if (! $mayRead || ! self::enabled($mayWrite)) $this->reject('access','Draft milestone WRITE authorization required.');
        if (! in_array($name,self::TOOLS,true)) $this->reject('name','Unknown draft milestone tool.');
        $v = $this->validate($name,$args);
        try {
            return DB::transaction(function () use ($name,$v,$owner,$mayWrite): array {
                $actor = User::query()->whereKey($owner->getKey())->lockForUpdate()->first();
                if (! $actor || $actor->role !== 'super_admin' || $actor->account_status !== 'active'
                    || ! self::enabled($mayWrite)) $this->reject('access','Active super administrator and WRITE authorization required.');
                $contract = FreelanceContract::query()->where('public_id',$v['contract_id'])
                    ->where('client_id',$actor->id)->lockForUpdate()->first();
                if (! $contract) $this->reject('contract_id','Authorized contract not found.');
                $canonical = $v;
                ksort($canonical);
                $digest = ProjectStateVersion::digest('request-v1',[$name,$canonical]);
                $prior = DB::table('mcp_project_operations')->where('actor_id',$actor->id)
                    ->where('request_id',$v['request_id'])->lockForUpdate()->first();
                if ($prior) {
                    if ($prior->tool !== $name || $prior->resource_reference !== $v['contract_id']
                        || ! hash_equals($prior->payload_digest,$digest)) $this->reject('request_id','Request ID already used with different arguments.');
                    $result = json_decode($prior->result,true,512,JSON_THROW_ON_ERROR);
                    ksort($result);
                    return [...$result,'replayed'=>true];
                }
                if (! hash_equals(ProjectStateVersion::contract((int)$contract->id,true),$v['expected_version']))
                    $this->reject('expected_version','Contract state changed. Read again.');
                $fields = $name === self::UPDATE ? array_intersect_key($v,array_flip(['title','description','amount','due_on'])) : null;
                $data = app(DraftMilestoneService::class)->change($actor,(int)$contract->id,$v['milestone_id'],$fields);
                $audit = AuditEvent::query()->create(['actor_id'=>$actor->id,'event'=>'mcp.phase5a.'.substr($name,9),'created_at'=>now()]);
                $result = ['reference'=>$v['contract_id'],'request_id'=>$v['request_id'],'audit_id'=>(int)$audit->id,
                    ...$data,'version'=>ProjectStateVersion::contract((int)$contract->id,true)];
                ksort($result);
                DB::table('mcp_project_operations')->insert(['actor_id'=>$actor->id,'request_id'=>$v['request_id'],
                    'tool'=>$name,'resource_reference'=>$v['contract_id'],'payload_digest'=>$digest,'audit_event_id'=>$audit->id,
                    'result'=>json_encode($result,JSON_THROW_ON_ERROR),'created_at'=>now()]);
                return [...$result,'replayed'=>false];
            },3);
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode()===404) $this->reject('milestone_id','Authorized milestone not found.');
            if ($e->getStatusCode()===409) $this->reject('contract_id','Only planned milestones in an unsent draft may change.');
            if ($e->getStatusCode()===403) $this->reject('access','Draft milestone WRITE authorization required.');
            throw $e;
        }
    }

    private function validate(string $name,array $args): array
    {
        $rules = [
            'contract_id'=>['required','string','regex:/^[1-9][0-9]{8}$/D'],
            'milestone_id'=>['required','integer','min:1'],
            'expected_version'=>['required','string','regex:/^[a-f0-9]{64}$/D'],
            'request_id'=>['required','string','uuid'],
            'confirm'=>['required','boolean'],
        ];
        if ($name===self::UPDATE) $rules += [
            'title'=>['required','string','min:5','max:180'],
            'description'=>['required','string','min:30','max:4000'],
            'amount'=>['required','string','regex:/^(0|[1-9][0-9]{0,9})(\.[0-9]{1,2})?$/D'],
            'due_on'=>['present','nullable','string','date_format:Y-m-d'],
        ];
        if (array_diff(array_keys($args),array_keys($rules))) $this->reject('arguments','Unsupported arguments.');
        foreach ($args as $key=>$value) {
            if ($value===null && in_array('nullable',$rules[$key],true)) continue;
            if (($key==='confirm' && $value!==true) || (in_array('integer',$rules[$key],true) && ! is_int($value))
                || (in_array('string',$rules[$key],true) && (! is_string($value) || ! mb_check_encoding($value,'UTF-8'))))
                $this->reject($key,'Invalid JSON scalar type or confirmation.');
            if (in_array($key,['title','description'],true)) {
                if (preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',$value)) $this->reject($key,'Only plain text is supported.');
                $args[$key]=trim($value);
            }
        }
        $v=Validator::make($args,$rules)->validate();
        $v['request_id']=strtolower($v['request_id']);
        return $v;
    }

    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
}
