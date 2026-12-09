<?php
namespace App\Support\SocialMedia;

use App\Models\{MarketplaceJob,MarketplaceListing,MediaAsset};
use App\Support\PreviewContentReview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ListingContent
{
    public const TYPES=['product'=>'Digital Products','project'=>'Projects','freelance'=>'Freelance','service'=>'Services','job'=>'Jobs'];

    private function listings()
    {
        return MarketplaceListing::query()->publiclyAvailable()->whereIn('type',MarketplaceListing::TYPES);
    }
    private function jobs()
    {
        return MarketplaceJob::query()->where('status','published');
    }
    private function excludeMarkers($query)
    {
        // Portable SQL coarse filter; the exact existing marker policy is
        // applied again to every returned record and to individual selection.
        foreach(['%[LAYOUT TEST%','%[DEMO%','%[SAMPLE%','%PREVIEW ONLY%'] as $pattern)
            $query->whereRaw('UPPER(title) NOT LIKE ?',[$pattern]);
        return $query;
    }
    public function search(string $q,string $type,int $page): array
    {
        $list=$this->excludeMarkers($this->listings())->select(['id','public_id','type','title','updated_at']);
        // Union columns must match order.
        $jobs=$this->excludeMarkers($this->jobs())->select(['id','public_id'])->selectRaw("'job' AS type")->addSelect(['title','updated_at']);
        if($type==='job')$query=$jobs->toBase();
        elseif($type!=='')$query=$list->where('type',$type)->toBase();
        else $query=$list->toBase()->unionAll($jobs->toBase());
        $outer=DB::query()->fromSub($query,'smm_catalog');
        if($q!=='')$outer->where(fn($b)=>$b->where('title','like','%'.$q.'%')->orWhere('public_id',$q));
        $rows=$outer->orderByDesc('updated_at')->orderBy('type')->orderByDesc('id')->simplePaginate(15,['*'],'page',$page);
        $listingIds=$rows->getCollection()->where('type','!=','job')->pluck('id');
        $jobIds=$rows->getCollection()->where('type','job')->pluck('id');
        $listings=$this->listings()->whereIn('id',$listingIds)->with(['featuredAsset','coverAsset'])->get()->keyBy('id');
        $jobs=$this->jobs()->whereIn('id',$jobIds)->with('featuredAsset')->get()->keyBy('id');
        $items=[];
        foreach($rows as $row){
            $model=$row->type==='job'?$jobs->get($row->id):$listings->get($row->id);
            if(!$model||PreviewContentReview::isPreviewTitle($model->title))continue;
            $items[]=$this->item($model);
        }
        return ['items'=>$items,'page'=>$page,'has_more'=>$rows->hasMorePages()];
    }
    public function find(string $type,string $id): array
    {
        abort_unless(isset(self::TYPES[$type])&&preg_match('/^[0-9]{9}$/D',$id),404);
        $model=$type==='job'?$this->jobs()->with('featuredAsset')->where('public_id',$id)->firstOrFail():$this->listings()->with(['featuredAsset','coverAsset'])->where('type',$type)->where('public_id',$id)->firstOrFail();
        abort_if(PreviewContentReview::isPreviewTitle($model->title),404);
        return $this->item($model);
    }
    /** Compose from published listing facts without inventing benefits or offers. */
    private function postBody(string $type,string $title,string $description,string $url): string
    {
        $category=match($type){
            'product'=>'Digital Product',
            'project'=>'Project',
            'freelance'=>'Freelance',
            'service'=>'Service',
            'job'=>'Job Opportunity',
        };
        $action=match($type){
            'product'=>'Explore the product details on Bambodia:',
            'project'=>'Discover the project on Bambodia:',
            'freelance'=>'Explore the freelance listing on Bambodia:',
            'service'=>'Explore the service details on Bambodia:',
            'job'=>'View the job details on Bambodia:',
        };
        $parts=[Str::limit($title,300,'…'),$category.' | Bambodia Marketplace'];
        if($description!=='')$parts[]=ListingPostText::excerpt($description,1800);
        $parts[]=$action."\n".$url;
        $parts[]='#Bambodia';
        return implode("\n\n",$parts);
    }
    private function item(MarketplaceListing|MarketplaceJob $model): array
    {
        $type=$model instanceof MarketplaceJob?'job':$model->type;
        $title=trim(strip_tags($model->title));
        $url=$model->publicUrl();
        $details=ListingPostText::description($model->description_html,(string)$model->description);
        $description=ListingPostText::excerpt($details,400);
        $body=$this->postBody($type,$title,$details,$url);
        $candidates=$this->imageCandidates($model);
        $asset=$candidates->first(fn($asset)=>$this->eligibleLinkedMedia($model,$asset));
        $mediaStatus=$asset?'approved':($candidates->isNotEmpty()?'restricted':'missing');
        $image=$asset?->previewUrl();
        $featured=$model->featuredAsset;
        $video=$featured&&$this->eligibleLinkedMedia($model,$featured)&&in_array($featured->mime_type,['video/mp4','video/webm'],true)?$featured->previewUrl():null;
        $color=$model->featured_kind==='color'&&preg_match('/^#[a-f0-9]{6}$/iD',(string)$model->featured_color)?$model->featured_color:null;
        $youtube=$model->featured_kind==='youtube'&&preg_match('/^[A-Za-z0-9_-]{11}$/D',(string)$model->featured_youtube_id)?$model->featured_youtube_id:null;
        $mediaKey=$asset?$type.':'.$model->public_id.':'.$asset->id.':'.hash('sha256',json_encode([$asset->updated_at?->format('Y-m-d H:i:s.u'),$asset->storage_disk,$asset->storage_path,$asset->mime_type,$asset->bytes,$asset->review_status],JSON_THROW_ON_ERROR)):null;
        $composerBody=$asset?app(TelegramListingMedia::class)->caption(['title'=>$title,'type_label'=>self::TYPES[$type],'description'=>$details],$url):$body;
        return ['media_status'=>$mediaStatus,'post_description'=>$details,'composer_media_key'=>$mediaKey,'composer_body'=>$composerBody,'type'=>$type,'type_label'=>self::TYPES[$type],'public_id'=>(string)$model->public_id,'title'=>$title,'description'=>$description,'url'=>$url,'body'=>$body,'image'=>$image,'image_asset_id'=>$asset?->id,'image_revision'=>$asset?->updated_at?->format('Y-m-d H:i:s.u'),'video'=>$video,'color'=>$color,'youtube'=>$youtube,'compose_url'=>route('dashboard.social-media.create',['listing_type'=>$type,'listing_id'=>$model->public_id])];
    }

    // A public listing is the approval boundary. A pending legacy asset review
    // is not a second gate. Only linked, owner-matching media is eligible.
    // Preserve an explicit rejection rather than silently override it.
    private function eligibleLinkedMedia(MarketplaceListing|MarketplaceJob $model,MediaAsset $asset): bool
    {
        $owner=$model instanceof MarketplaceJob?$model->client_id:$model->user_id;
        return (int)$owner>0 && (int)$asset->user_id===(int)$owner
            && in_array($asset->review_status,['pending','approved'],true);
    }

    private function imageCandidates(MarketplaceListing|MarketplaceJob $model): \Illuminate\Support\Collection
    {
        $eligible=fn($asset)=>$asset && in_array($asset->mime_type,['image/jpeg','image/png','image/webp','image/gif'],true);
        $candidates=collect([$model->featuredAsset,$model instanceof MarketplaceListing?$model->coverAsset:null])->filter($eligible);
        $ids=array_slice(array_values(array_filter((array)$model->gallery_media_ids,fn($id)=>is_int($id)||ctype_digit((string)$id))),0,30);
        if($ids){
            $assets=MediaAsset::whereIn('id',$ids)->whereIn('mime_type',['image/jpeg','image/png','image/webp','image/gif'])->get()->keyBy('id');
            foreach($ids as $id)if($assets->has($id))$candidates->push($assets->get($id));
        }
        return $candidates->unique('id')->values();
    }
}
