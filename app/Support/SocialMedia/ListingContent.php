<?php
namespace App\Support\SocialMedia;

use App\Models\{MarketplaceJob,MarketplaceListing};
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
        if($description!=='')$parts[]=Str::limit($description,900,'…');
        $parts[]=$action."\n".$url;
        $parts[]='#Bambodia';
        return implode("\n\n",$parts);
    }
    private function item(MarketplaceListing|MarketplaceJob $model): array
    {
        $type=$model instanceof MarketplaceJob?'job':$model->type;
        $title=trim(strip_tags($model->title));
        $url=$model->publicUrl();
        $details=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags((string)$model->description),ENT_QUOTES|ENT_HTML5,'UTF-8'))??'');
        $description=Str::limit($details,400,'…');
        $body=$this->postBody($type,$title,$details,$url);
        $asset=$model->featuredAsset;
        if(!$asset?->isApproved()||!in_array($asset->mime_type,['image/jpeg','image/png','image/webp'],true))$asset=$model instanceof MarketplaceListing?$model->coverAsset:null;
        $image=$asset?->isApproved()&&in_array($asset->mime_type,['image/jpeg','image/png','image/webp'],true)?$asset->previewUrl():null;
        return ['type'=>$type,'type_label'=>self::TYPES[$type],'public_id'=>(string)$model->public_id,'title'=>$title,'description'=>$description,'url'=>$url,'body'=>$body,'image'=>$image,'compose_url'=>route('dashboard.social-media.create',['listing_type'=>$type,'listing_id'=>$model->public_id])];
    }
}
