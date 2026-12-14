<?php
namespace App\Support\Mcp;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Hash,Validator};
use Illuminate\Validation\ValidationException;

/** Internal foundation only. No route or MCP registration; never enqueues posts. */
final class SocialMediaScheduleApproval
{
    public function issue(Request $request): array
    {
        if(config('mcp_social.approval_enabled')!==true||!$request->hasSession()
            ||!($actor=Auth::guard('web')->user())||!$actor instanceof User
            ||!$request->user('web')||$request->user('web')->getAuthIdentifier()!==$actor->getAuthIdentifier())
            $this->reject('access','Dashboard confirmation is unavailable.');
        $v=Validator::make($request->only(['items','change','preview_digest','confirm','password']),[
            'items'=>'required_without:change|prohibits:change|array|list|min:1|max:30','change'=>'required_without:items|prohibits:items|array','preview_digest'=>'required|regex:/^[a-f0-9]{64}$/D',
            'confirm'=>'required|accepted','password'=>'required|string|max:1024'])->validate();
        return DB::transaction(function()use($actor,$v){
            $fresh=User::query()->lockForUpdate()->find($actor->id);
            if(!$fresh||!Hash::check($v['password'],$fresh->getAuthPassword()))
                $this->reject('password','Current password confirmation failed.');
            $preview=app(SocialMediaSchedulePreview::class)->build(array_intersect_key($v,array_flip(['items','change'])),$fresh,true,true);
            if(!hash_equals($preview['preview_digest'],$v['preview_digest']))
                $this->reject('preview_digest','The reviewed schedule changed; preview again.');
            $reference=bin2hex(random_bytes(32));
            $expires=now()->addMinutes(10);
            DB::table('mcp_social_schedule_approvals')->insert([
                'actor_id'=>$fresh->id,'reference_hash'=>hash('sha256',$reference),
                'operation'=>$preview['operation'],'preview_digest'=>$preview['preview_digest'],
                'expires_at'=>$expires,'created_at'=>now()]);
            return ['approval_ref'=>$reference,'operation'=>$preview['operation'],'expires_at'=>$expires->toIso8601String(),'scheduled'=>false];
        },1);
    }

    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
}
