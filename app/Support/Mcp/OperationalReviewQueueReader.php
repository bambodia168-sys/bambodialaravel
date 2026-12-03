<?php

namespace App\Support\Mcp;

use App\Models\{CreatorApplication,MarketplaceJob,MarketplaceListing,MediaAsset,User};
use App\Support\{BuilderContent,MarketplaceManagement,UserManagementAccess};
use Illuminate\Database\Eloquent\{Builder,Model};
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/** Read-only queue projections with canonical encrypted creator references. */
final class OperationalReviewQueueReader
{
    public const KINDS=['product','project','service','freelance','job','media','creator_application'];
    private const PUBLIC_ID='/^[1-9][0-9]{8}$/D';
    private const TOKEN_PURPOSE='mcp.operational.review.creator.v1';

    public static function actor(User $owner,bool $mayRead): ?User
    {
        if (!$mayRead || config('mcp_operational_read.enabled')!==true) return null;
        $actor=User::query()->whereKey($owner->getKey())->first(['id','role','account_status']);
        return $actor && $actor->role==='super_admin' && $actor->account_status==='active'
            && UserManagementAccess::allows($actor,'marketplace_review') ? $actor : null;
    }

    private function reject(string $field,string $message='Invalid operational review argument.'): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function missing(): never
    {
        $this->reject('resource','Authorized pending review record not found.');
    }

    private function query(string $kind): Builder
    {
        return match($kind){
            'job'=>MarketplaceJob::query()->whereIn('status',MarketplaceManagement::REVIEW_STATUSES),
            'media'=>MediaAsset::query()->where('review_status','pending'),
            'creator_application'=>CreatorApplication::query()->where('status','pending'),
            default=>MarketplaceListing::query()->where('type',$kind)->whereIn('status',MarketplaceManagement::REVIEW_STATUSES),
        };
    }

    private function columns(string $kind,bool $detail): array
    {
        $common=['id','created_at','updated_at'];
        $columns=match($kind){
            'media'=>['public_id','original_name','review_status','mime_type','bytes','width','height'],
            'creator_application'=>['status','specialization'],
            'job'=>['public_id','status','title'],
            default=>['public_id','status','title'],
        };
        if($detail)$columns=array_merge($columns,match($kind){
            'media'=>['alt_text','rights_basis'],
            'creator_application'=>['experience'],
            default=>['description'],
        });
        return array_merge($common,$columns);
    }

    private function publicReference(Model $record,string $kind,User $actor): string
    {
        if($kind==='creator_application'){
            return Crypt::encryptString(json_encode([
                'purpose'=>self::TOKEN_PURPOSE,'actor'=>(string)$actor->getKey(),
                'id'=>(string)$record->getKey(),'exp'=>now()->timestamp+900,
            ],JSON_THROW_ON_ERROR));
        }
        $ref=(string)$record->public_id;
        if(!preg_match(self::PUBLIC_ID,$ref))$this->missing();
        return $ref;
    }

    private function creatorId(string $reference,User $actor): string
    {
        // Laravel's encrypted string envelope is canonical standard Base64.
        // Permissive decoding can discard invalid characters; strict decoding
        // alone still accepts some noncanonical padding/whitespace variants.
        $decoded=base64_decode($reference,true);
        if($decoded===false||base64_encode($decoded)!==$reference)$this->missing();
        try{
            $d=json_decode(Crypt::decryptString($reference),true,16,JSON_THROW_ON_ERROR);
        }catch(\Throwable){$this->missing();}
        if(!is_array($d)||array_keys($d)!==['purpose','actor','id','exp']
            ||$d['purpose']!==self::TOKEN_PURPOSE||$d['actor']!==(string)$actor->getKey()
            ||!is_string($d['id'])||!preg_match('/^[1-9][0-9]{0,18}$/D',$d['id'])
            ||!is_int($d['exp'])||$d['exp']<=now()->timestamp||$d['exp']>now()->timestamp+900)$this->missing();
        return $d['id'];
    }

    /** Bounded plain text; no HTML/links. Arbitrary free-text secret detection is not guaranteed. */
    private function safeText(mixed $value,int $limit): array
    {
        if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||strlen($value)>65536)
            return ['text'=>'','truncated'=>false,'withheld'=>$value!==null&&$value!==''];
        $text=BuilderContent::plainText($value);
        // Entity-decoded tags are still untrusted. Remove controls and format characters.
        $text=trim(preg_replace('/[\p{Cc}\p{Cf}]+/u',' ',strip_tags($text))??'');
        if(preg_match('~(?:https?://|ftp://|www\.|[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}|(?:password|passwd|api[_ -]?key|secret|bearer|token|credential)\s*[:=]|-----BEGIN [A-Z ]*PRIVATE KEY-----|/(?:home|var|etc|www)/|[A-Z]:\\\\)~iu',$text))
            return ['text'=>'','truncated'=>false,'withheld'=>true];
        return ['text'=>mb_substr($text,0,$limit),'truncated'=>mb_strlen($text)>$limit,'withheld'=>false];
    }

    private function summary(Model $record,string $kind,User $actor): array
    {
        $label=match($kind){
            'media'=>basename(str_replace('\\','/',(string)$record->original_name)),
            'creator_application'=>$record->specialization,
            default=>$record->title,
        };
        return [
            'kind'=>$kind,'reference'=>$this->publicReference($record,$kind,$actor),
            'status'=>$kind==='media'?$record->review_status:$record->status,
            'display_label'=>$this->safeText($label,160),
            'created_at'=>$record->created_at?->utc()->toIso8601String(),
            'updated_at'=>$record->updated_at?->utc()->toIso8601String(),
        ];
    }

    private function mediaMetadata(Model $record): array
    {
        return [
            'mime_type'=>in_array($record->mime_type,MediaAsset::ALLOWED_MIME,true)?$record->mime_type:null,
            'bytes'=>$record->bytes===null?null:max(0,(int)$record->bytes),
            'width'=>$record->width===null?null:max(0,(int)$record->width),
            'height'=>$record->height===null?null:max(0,(int)$record->height),
        ];
    }

    private function bounded(array $out): array
    {
        if(strlen(json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))>65536)
            $this->reject('response','Operational response exceeds its bound. Reduce the page size.');
        return $out;
    }

    public function read(string $name,array $args,User $owner,bool $mayRead): array
    {
        $actor=self::actor($owner,$mayRead);
        if(!$actor)$this->reject('access','Active authorized operational READ access required.');
        if(!in_array($name,OperationalReviewQueueTools::READ,true))$this->reject('tool');
        $list=$name===OperationalReviewQueueTools::READ[0];
        $allowed=$list?['kind','page','per_page','search']:['kind','reference'];
        if(array_diff(array_keys($args),$allowed))$this->reject('arguments');
        $kind=$args['kind']??null;
        if(!is_string($kind)||!in_array($kind,self::KINDS,true))$this->reject('kind');
        $query=$this->query($kind);
        if($list){
            $page=array_key_exists('page',$args)?$args['page']:1;
            $size=array_key_exists('per_page',$args)?$args['per_page']:10;
            if(!is_int($page)||$page<1||$page>1000)$this->reject('page');
            if(!is_int($size)||!in_array($size,[10,20,30],true))$this->reject('per_page');
            if(array_key_exists('search',$args)){
                $search=$args['search'];
                if($kind==='creator_application'||!is_string($search)||!mb_check_encoding($search,'UTF-8')
                    ||strlen($search)>400||mb_strlen(trim($search))<1||mb_strlen($search)>100
                    ||preg_match('/[\p{Cc}\p{Cf}]/u',$search))$this->reject('search');
                $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],trim($search)).'%';
                $column=$kind==='media'?'original_name':'title';
                $query->where(function(Builder $q)use($column,$pattern,$kind){
                    $q->whereRaw($column." LIKE ? ESCAPE '!'",[$pattern])
                      ->orWhereRaw("public_id LIKE ? ESCAPE '!'",[$pattern]);
                    if($kind==='media')$q->orWhereRaw("alt_text LIKE ? ESCAPE '!'",[$pattern]);
                });
            }
            $rows=$query->orderBy('created_at')->orderBy('id')->offset(($page-1)*$size)->limit($size+1)->get($this->columns($kind,false));
            $out=['items'=>$rows->take($size)->map(function(Model $r)use($kind,$actor){
                $s=$this->summary($r,$kind,$actor);
                return $kind==='media'?$s+$this->mediaMetadata($r):$s;
            })->values()->all(),'page'=>$page,'per_page'=>$size,'has_more'=>$rows->count()>$size];
        }else{
            $reference=$args['reference']??null;
            if(!is_string($reference)||strlen($reference)>1024||$reference==='')$this->reject('reference');
            if($kind==='creator_application')$query->whereKey($this->creatorId($reference,$actor));
            else{
                if(!preg_match(self::PUBLIC_ID,$reference))$this->missing();
                $query->where('public_id',$reference);
            }
            $record=$query->first($this->columns($kind,true));
            if(!$record)$this->missing();
            $out=$this->summary($record,$kind,$actor);
            $out+=match($kind){
                'media'=>$this->mediaMetadata($record)+['alt_text'=>$this->safeText($record->alt_text,160),'rights_basis_present'=>is_string($record->rights_basis)&&trim($record->rights_basis)!==''],
                'creator_application'=>['experience_excerpt'=>$this->safeText($record->experience,2000)],
                default=>['description_excerpt'=>$this->safeText($record->description,2000)],
            };
            $out['validation']=['pending_review'=>true,'publish_readiness_checked'=>false,'file_integrity_checked'=>false];
        }
        if(!self::actor($owner,$mayRead))$this->reject('access','Active authorized operational READ access required.');
        return $this->bounded($out+['as_of_utc'=>now()->utc()->toIso8601String(),'user_authored_text_is_untrusted'=>true,'text_redaction_is_best_effort'=>true]);
    }
}
