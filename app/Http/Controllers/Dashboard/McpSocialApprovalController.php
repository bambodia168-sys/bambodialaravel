<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Mcp\{SocialMediaSchedulePreview,SocialMediaScheduleApproval};
use App\Support\SocialMedia\PublicationBatch;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class McpSocialApprovalController extends Controller
{
    private function authorized(Request $request): User
    {
        abort_unless(config('mcp_social.preview_enabled')===true&&config('mcp_social.approval_enabled')===true
            &&config('social_media.enabled')===true,404);
        $actor=$request->user('web');
        abort_unless($actor instanceof User&&$actor->role==='super_admin'&&app(PublicationBatch::class)->allowed($actor),403);
        return $actor;
    }
    private function page(array $data=[],int $status=200)
    {
        return response()->view('dashboard.social-media.mcp-approval',$data,$status,[
            'Cache-Control'=>'no-store, private','Referrer-Policy'=>'no-referrer',
            'X-Content-Type-Options'=>'nosniff','X-Frame-Options'=>'DENY',
            'Content-Security-Policy'=>"default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        ]);
    }
    public function index(Request $request)
    {
        $this->authorized($request);
        return $this->page();
    }
    private function items(Request $request): array
    {
        $data=$request->validate(['items_json'=>'required|string|max:16000']);
        try{$items=json_decode($data['items_json'],true,16,JSON_THROW_ON_ERROR);}
        catch(\JsonException){throw ValidationException::withMessages(['items_json'=>'Invalid schedule JSON.']);}
        if(!is_array($items)||!array_is_list($items))throw ValidationException::withMessages(['items_json'=>'Provide a JSON array of schedule items.']);
        return $items;
    }
    public function review(Request $request)
    {
        $actor=$this->authorized($request);
        try{
            $items=$this->items($request);
            $preview=app(SocialMediaSchedulePreview::class)->preview(['items'=>$items],$actor,true);
            return $this->page(['preview'=>$preview,'itemsJson'=>json_encode($items,JSON_THROW_ON_ERROR)]);
        }catch(ValidationException|HttpExceptionInterface $e){
            return $this->page(['error'=>'Schedule could not be reviewed. Check the drafts, times and permissions.'],422);
        }
    }
    public function approve(Request $request)
    {
        $this->authorized($request);
        try{
            $request->merge(['items'=>$this->items($request)]);
            $receipt=app(SocialMediaScheduleApproval::class)->issue($request);
            return $this->page(['receipt'=>$receipt]);
        }catch(ValidationException|HttpExceptionInterface $e){
            // Render a fresh response: no redirect, old input, password or reference in the session.
            return $this->page(['error'=>'Approval rejected. Review the current schedule and confirm your password again.'],422);
        }finally{$request->request->remove('password');$request->json()->remove('password');}
    }
}
