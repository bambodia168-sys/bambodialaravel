<?php

namespace App\Support\Mcp;

use App\Models\{SupportTicket, SupportMessage, User};
use App\Support\{BuilderContent, SupportMessageContent, SupportTicketContext, SupportTicketTable, UserManagementAccess};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use DateTimeImmutable;
use DateTimeZone;

/** Conservative support metadata projection; arbitrary free text never leaves this reader. */
final class OperationalSupportReader
{
    public const SCOPES = ['own', 'managed'];
    // Fixed, reviewed output vocabulary. No arbitrary customer text, names,
    // identifiers, URLs or fragments of unknown sentences are returned.
    private const SAFE_PHRASES = [
        'General question', 'License and activation', 'Installation and setup',
        'Customization and integration', 'Bug report', 'Technical assistance',
        'Payment and billing', 'Purchase and delivery', 'Account access', 'Other request',
        'Download issue', 'Installation issue', 'Activation issue', 'Payment issue',
        'The download is not working.', 'The installation is not working.',
        'The activation is not working.', 'The payment did not complete.',
        'I cannot access my account.', 'I need help with installation.',
        'I need help with activation.', 'Please provide an update.',
        'We are investigating the issue.', 'Please try again.',
        'The issue has been resolved.', 'The issue is not resolved.',
        'Thank you.', 'Thank you for your help.',
    ];
    private const COLUMNS = ['id','public_id','user_id','subject','status','issue_type','context_type','assigned_to','created_at','updated_at'];

    public static function actor(User $owner, bool $mayRead, string $scope): ?User
    {
        if (!$mayRead || config('mcp_operational_read.enabled') !== true || !in_array($scope,self::SCOPES,true)) return null;
        $actor = User::query()->whereKey($owner->getKey())->first(['id','role','account_status']);
        // Keep the accepted MCP super-admin restriction, including for own.
        if (!$actor || $actor->role !== 'super_admin' || $actor->account_status !== 'active') return null;
        if ($scope === 'managed' && !UserManagementAccess::allows($actor,'support_center')) return null;
        return $actor;
    }

    private function reject(string $field, string $message = 'Invalid support READ argument.'): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function missing(): never
    {
        $this->reject('resource','Authorized support ticket not found.');
    }

    private function scoped(User $actor,string $scope): Builder
    {
        $q=SupportTicket::query(); // Native SoftDeletes scope remains active.
        return $scope==='own' ? $q->where('user_id',$actor->getKey()) : $q;
    }

    private function page(array $a,string $key,int $default,array $sizes=[]): int
    {
        $v=array_key_exists($key,$a)?$a[$key]:$default;
        if(!is_int($v)||($sizes? !in_array($v,$sizes,true):($v<1||$v>1000)))$this->reject($key);
        return $v;
    }

    private function date(string $key,mixed $v): DateTimeImmutable
    {
        if(!is_string($v)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$v))$this->reject($key);
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('UTC'));
        if(!$d||$d->format('Y-m-d')!==$v||$d->format('Y')<'1000')$this->reject($key);
        return $d;
    }

    /** Return fixed phrases only, after native HTML sanitation and text conversion.
     * If any line is not explicitly allowed, withhold the entire value.
     */
    private function safeText(mixed $value,bool $message=false): array
    {
        $hidden=['text'=>null,'withheld'=>true,'truncated'=>false];
        if(!is_string($value)||strlen($value)>40000||!mb_check_encoding($value,'UTF-8'))return $hidden;
        if(preg_match('/[\p{Cc}\p{Cf}]/u',str_replace(["\r","\n","\t"],'',$value)))return $hidden;
        if(!$message){
            foreach(self::SAFE_PHRASES as $phrase)if($value===$phrase)return ['text'=>$phrase,'withheld'=>false,'truncated'=>false];
            return $hidden;
        }
        // Reject markup that can conceal attachments, secrets, or active content.
        // Only simple formatting tags without attributes may participate.
        if(preg_match('~<(?!/?(?:p|div|br|strong|b|em|i|u)(?:\s*/?>))~i',$value))return $hidden;
        try{$text=BuilderContent::plainText(SupportMessageContent::display($value));}
        catch(\Throwable){return $hidden;}
        if(!is_string($text)||$text===''||strlen($text)>2000)return $hidden;
        $lines=preg_split('/\n+/',$text);
        if(!is_array($lines)||count($lines)>10)return $hidden;
        $safe=[];
        foreach($lines as $line){
            $match=null;
            foreach(self::SAFE_PHRASES as $phrase)if(trim($line)===$phrase){$match=$phrase;break;}
            if($match===null)return $hidden;
            $safe[]=$match;
        }
        return ['text'=>implode("\n",$safe),'withheld'=>false,'truncated'=>false];
    }

    private function summary(SupportTicket $t,User $actor): array
    {
        $ref=(string)$t->public_id;
        if(!preg_match('/^[1-9][0-9]{8}$/D',$ref))$this->missing();
        return [
            'ticket_id'=>$ref,
            'subject'=>$this->safeText($t->subject),
            'status'=>array_key_exists((string)$t->status,SupportTicket::STATUSES)?$t->status:'unknown',
            'issue_type'=>array_key_exists((string)$t->issue_type,SupportTicketContext::ISSUES)?$t->issue_type:'unknown',
            'context_type'=>in_array($t->context_type,['listing','job','order'],true)?$t->context_type:null,
            'relationship'=>(string)$t->user_id===(string)$actor->getKey()?'owner':'managed',
            'assigned'=>$t->assigned_to!==null,
            'created_at'=>$t->created_at?->utc()->toIso8601String(),
            'updated_at'=>$t->updated_at?->utc()->toIso8601String(),
        ];
    }

    private function filter(Builder $query,array $args): Builder
    {
        $filters=['q'=>'','status'=>'','issue_type'=>'','updated_from'=>'','updated_to'=>'','assigned_to'=>'','per_page'=>10];
        foreach(['status'=>array_keys(SupportTicket::STATUSES),'issue_type'=>array_keys(SupportTicketContext::ISSUES)] as $field=>$choices){
            if(array_key_exists($field,$args)){
                if(!is_string($args[$field])||!in_array($args[$field],$choices,true))$this->reject($field);
                $filters[$field]=$args[$field];
            }
        }
        if(array_key_exists('updated_from',$args)||array_key_exists('updated_to',$args)){
            $from=$this->date('updated_from',$args['updated_from']??null);
            $to=$this->date('updated_to',$args['updated_to']??null);
            if($to<$from||$from->diff($to)->days>89)$this->reject('updated_to','Provide an inclusive date range of at most 90 days.');
            $filters['updated_from']=$from->format('Y-m-d');$filters['updated_to']=$to->format('Y-m-d');
        }
        // Native status/issue/date filters, never the dashboard's assignee or raw text search.
        $query=SupportTicketTable::apply($query,$filters,false);
        if(array_key_exists('q',$args)){
            $q=$args['q'];
            if(!is_string($q)||!preg_match('/^[A-Za-z0-9 .&-]{1,100}$/D',$q)||trim($q)!==$q)$this->reject('q');
            $matches=array_values(array_filter(self::SAFE_PHRASES,fn($p)=>stripos($p,$q)!==false));
            if(preg_match('/^[0-9]{1,9}$/D',$q)){
                $query->where('public_id','like',$q.'%');
            }elseif($matches){
                // Search only fixed, known-safe subjects, not arbitrary private ticket content.
                $query->whereIn('subject',$matches);
            }else{$this->reject('q','Search by public ticket ID prefix or a supported safe subject phrase.');}
        }
        return $query;
    }

    public function read(string $name,array $args,User $owner,bool $mayRead): array
    {
        if(!in_array($name,OperationalSupportTools::READ,true))$this->reject('name');
        $list=$name===OperationalSupportTools::READ[0];
        $allowed=$list?['scope','status','issue_type','q','updated_from','updated_to','page','per_page']:
            ['scope','ticket_id','include_messages','message_page','message_per_page'];
        if(array_diff(array_keys($args),$allowed))$this->reject('arguments');
        $scope=array_key_exists('scope',$args)?$args['scope']:'own';
        if(!is_string($scope)||!in_array($scope,self::SCOPES,true))$this->reject('scope');
        $actor=self::actor($owner,$mayRead,$scope);
        if(!$actor)$this->reject('access','Active authorized support READ access required.');
        $query=$this->scoped($actor,$scope);
        if($list){
            $page=$this->page($args,'page',1);$size=$this->page($args,'per_page',10,[10,20,30]);
            $rows=$this->filter($query,$args)->orderByDesc('updated_at')->orderByDesc('id')->offset(($page-1)*$size)->limit($size+1)->get(self::COLUMNS);
            $out=['items'=>$rows->take($size)->map(fn($t)=>$this->summary($t,$actor))->values()->all(),
                'page'=>$page,'per_page'=>$size,'has_more'=>$rows->count()>$size];
        }else{
            $ref=$args['ticket_id']??null;
            if(!is_string($ref)||!preg_match('/^[1-9][0-9]{8}$/D',$ref))$this->missing();
            $include=array_key_exists('include_messages',$args)?$args['include_messages']:false;
            if(!is_bool($include))$this->reject('include_messages');
            if(!$include&&(array_key_exists('message_page',$args)||array_key_exists('message_per_page',$args)))$this->reject('include_messages');
            $ticket=$query->where('public_id',$ref)->first(self::COLUMNS);
            if(!$ticket)$this->missing();
            $out=$this->summary($ticket,$actor)+['messages_included'=>$include];
            if($include){
                $page=$this->page($args,'message_page',1);$size=$this->page($args,'message_per_page',10,[10,20]);
                // Only ticket-scoped messages and author role; no attachment or credential relationship.
                $rows=SupportMessage::query()->where('support_ticket_id',$ticket->getKey())
                    ->with('author:id,role')->orderBy('created_at')->orderBy('id')->offset(($page-1)*$size)->limit($size+1)
                    ->get(['id','support_ticket_id','user_id','body','created_at']);
                $out['messages']=$rows->take($size)->map(function($m)use($ticket){
                    $role=(string)$m->user_id===(string)$ticket->user_id?'owner':
                        (in_array($m->author?->role,['staff','admin','super_admin'],true)?'staff':'other');
                    return ['author_relationship'=>$role,'created_at'=>$m->created_at?->utc()->toIso8601String(),
                        'excerpt'=>$this->safeText($m->body,true)];
                })->values()->all();
                $out+=['message_page'=>$page,'message_per_page'=>$size,'messages_has_more'=>$rows->count()>$size];
            }
            // Recheck scope and soft-delete visibility before returning.
            if(!$this->scoped($actor,$scope)->whereKey($ticket->getKey())->exists())$this->missing();
        }
        if(!self::actor($owner,$mayRead,$scope))$this->reject('access','Active authorized support READ access required.');
        $out+=['scope'=>$scope,'as_of_utc'=>now()->utc()->toIso8601String(),
            'text_policy'=>'reviewed_phrases_only','user_authored_text_is_untrusted'=>true];
        if(strlen(json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))>65536)
            $this->reject('response','Operational response exceeds its bound. Reduce the page size.');
        return $out;
    }
}
