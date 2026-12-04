<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\SocialMedia\ListingContent;
use Illuminate\Http\Request;

final class SocialMediaListingController extends Controller
{
    private function filters(Request $request): array
    {
        abort_unless(config('social_media.enabled')===true,404);
        $data=$request->validate(['q'=>'nullable|string|max:100','type'=>'nullable|in:product,project,freelance,service,job','page'=>'nullable|integer|min:1|max:10000']);
        return ['q'=>trim($data['q']??''),'type'=>$data['type']??'','page'=>(int)($data['page']??1)];
    }
    public function index(Request $request,ListingContent $catalog)
    {
        $filters=$this->filters($request);
        $result=$catalog->search($filters['q'],$filters['type'],$filters['page']);
        return view('dashboard.social-media.listings',compact('filters','result'));
    }
    public function search(Request $request,ListingContent $catalog)
    {
        $filters=$this->filters($request);
        return response()->json($catalog->search($filters['q'],$filters['type'],$filters['page']))->header('Cache-Control','private, no-store');
    }
}
