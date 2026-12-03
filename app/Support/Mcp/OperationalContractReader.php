<?php

namespace App\Support\Mcp;

use App\Models\{FreelanceContract,ContractMilestone,User};
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Participant-only contract financial and lifecycle metadata. No arbitrary text. */
final class OperationalContractReader
{
    private const MAX_MILESTONES=20;
    private const STATUSES=['planned','submitted','revision_requested','accepted'];

    public static function actor(User $owner,bool $mayRead,bool $lock=false): ?User
    {
        if(!$mayRead||config('mcp_operational_read.enabled')!==true)return null;
        $q=User::query()->whereKey($owner->getKey());
        $actor=($lock?$q->lockForUpdate():$q)->first(['id','role','account_status']);
        return $actor&&$actor->role==='super_admin'&&$actor->account_status==='active'?$actor:null;
    }

    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function missing(): never
    {
        $this->reject('contract_id','Authorized contract not found.');
    }

    private function review(): never
    {
        $this->reject('integrity','Contract metadata requires review.');
    }

    private function cents(mixed $amount): int
    {
        if(!is_string($amount)||!preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D',$amount,$m))$this->review();
        return (int)$m[1]*100+(int)$m[2];
    }

    private function decimal(int $cents): string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }

    public function read(array $args,User $owner,bool $mayRead): array
    {
        if(array_diff(array_keys($args),['contract_id']))$this->reject('arguments','Unsupported arguments.');
        $id=$args['contract_id']??null;
        if(!is_string($id)||!preg_match('/^[1-9][0-9]{8}$/D',$id))$this->missing();
        try{
            return DB::transaction(function()use($id,$owner,$mayRead):array{
                $actor=self::actor($owner,$mayRead,true);
                if(!$actor)$this->reject('access','Active authorized contract READ access required.');
                // No management or commerce bypass; same predicate as native
                // contracts_list and milestones_list. Parent locked before children.
                $contract=ProjectReadTools::contractScope($actor)->where('public_id',$id)->lockForUpdate()
                    ->first(['id','public_id','client_id','freelancer_id','status','currency','agreed_budget',
                        'terms_sha256','created_at','updated_at','offered_at','accepted_at','completed_at','cancelled_at','freelancer_completed_at']);
                if(!$contract||!$contract->isParticipant((int)$actor->id))$this->missing();
                $client=(int)$contract->client_id===(int)$actor->id;
                if(!$client&&$contract->status==='draft')$this->missing();
                if($contract->currency!=='USD')$this->review();
                $budget=$this->cents((string)$contract->agreed_budget);
                $rows=ContractMilestone::query()->where('freelance_contract_id',$contract->id)
                    ->orderBy('sequence')->orderBy('id')->limit(self::MAX_MILESTONES+1)->lockForUpdate()
                    ->get(['id','sequence','amount','status','due_on','accepted_at']);
                if($rows->count()>self::MAX_MILESTONES)$this->review();
                $counts=array_fill_keys(self::STATUSES,0);$amounts=array_fill_keys(self::STATUSES,0);
                $sequences=[];$items=[];$allocated=0;
                foreach($rows as $m){
                    $seq=(int)$m->sequence;
                    if($seq<1||$seq>self::MAX_MILESTONES||isset($sequences[$seq])||!array_key_exists((string)$m->status,$counts))$this->review();
                    $sequences[$seq]=true;
                    $amount=$this->cents((string)$m->amount);$allocated+=$amount;
                    $counts[$m->status]++;$amounts[$m->status]+=$amount;
                    $items[]=['sequence'=>$seq,'status'=>$m->status,'amount'=>$this->decimal($amount),
                        'due_on'=>$m->due_on?->format('Y-m-d'),'accepted_at'=>$m->accepted_at?->utc()->toIso8601String()];
                }
                // Native digest and signed draft version internally read text,
                // only after the bounded milestone check; never return that text,
                // raw seal digest, or participant primary keys.
                $seal='not_applicable';$version=null;
                if($contract->offered_at!==null){
                    $full=FreelanceContract::query()->whereKey($contract->id)->firstOrFail();
                    $digest=$full->terms_sha256;
                    $seal=!is_string($digest)||$digest===''?'absent':
                        (preg_match('/^[a-f0-9]{64}$/D',$digest)&&hash_equals($digest,$full->termsDigest())?'matches':'review_required');
                }elseif($contract->status==='draft'&&$client){
                    $version=ProjectStateVersion::contract((int)$contract->id,true);
                }elseif(in_array($contract->status,['offered','active','disputed','completed','declined'],true)){
                    $seal='review_required';
                }
                if(!self::actor($owner,$mayRead,true)||!ProjectReadTools::contractScope($actor)->whereKey($contract->id)->exists())$this->missing();
                return [
                    'contract_id'=>(string)$contract->public_id,'relationship'=>$client?'client':'freelancer',
                    'status'=>$contract->status,'currency'=>'USD','agreed_budget'=>$this->decimal($budget),
                    'allocated_amount'=>$this->decimal($allocated),'accepted_amount'=>$this->decimal($amounts['accepted']),
                    'unallocated_amount'=>$allocated<=$budget?$this->decimal($budget-$allocated):null,
                    'allocation_matches_budget'=>$allocated===$budget,'allocation_exceeds_budget'=>$allocated>$budget,
                    'milestone_count'=>$rows->count(),'accepted_milestone_count'=>$counts['accepted'],
                    'milestone_status_counts'=>$counts,'milestone_status_amounts'=>array_map(fn($v)=>$this->decimal($v),$amounts),
                    'milestones'=>$items,'amount_basis'=>'Contractual amounts and milestone acceptance, not payment, escrow or settlement.',
                    'terms_seal_status'=>$seal,'version'=>$version,
                    'text_withheld'=>true,'created_at'=>$contract->created_at?->utc()->toIso8601String(),
                    'updated_at'=>$contract->updated_at?->utc()->toIso8601String(),
                    'offered_at'=>$contract->offered_at?->utc()->toIso8601String(),
                    'accepted_at'=>$contract->accepted_at?->utc()->toIso8601String(),
                    'completed_at'=>$contract->completed_at?->utc()->toIso8601String(),
                    'cancelled_at'=>$contract->cancelled_at?->utc()->toIso8601String(),
                    'freelancer_completed_at'=>$contract->freelancer_completed_at?->utc()->toIso8601String(),
                    'as_of_utc'=>now()->utc()->toIso8601String(),
                ];
            },3);
        }catch(ModelNotFoundException $e){$this->missing();}
        catch(ValidationException $e){throw $e;}
        catch(\Throwable $e){$this->reject('availability','Contract metadata unavailable; integrity review may be required.');}
    }
}
