<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\{AuditEvent,SocialMediaPage};
use App\Support\SocialMedia\TelegramListingPublisher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TelegramComposerController extends Controller
{
    public function connect(Request $request,TelegramListingPublisher $telegram)
    {
        abort_unless($telegram->composerAvailable(),404);
        $request->validate(['password'=>'required|current_password']);
        abort_unless($telegram->verifyDestination(),422,'The configured Telegram group could not be verified.');
        DB::transaction(function()use($request,$telegram){
            $identity=['provider'=>SocialMediaPage::TELEGRAM_PROVIDER,'provider_page_id'=>$telegram->chatId()];
            $page=SocialMediaPage::firstOrCreate($identity,['name'=>'Bambodia Telegram Group','connected_by'=>$request->user()->id]);
            $page=SocialMediaPage::lockForUpdate()->findOrFail($page->id);
            abort_if($page->access_token!==null,409,'Unexpected saved token. Contact the site administrator.');
            // Rechecking an existing authorized connection must not invalidate
            // queued approvals by updating its timestamp or owner.
            $owner=\App\Models\User::find($page->connected_by);
            if($page->verified_at && !$page->disconnected_at && $owner && app(\App\Support\SocialMedia\PublicationBatch::class)->allowed($owner))return;
            $page->update(['name'=>'Bambodia Telegram Group','connected_by'=>$request->user()->id,'verified_at'=>now(),'expires_at'=>null,'disconnected_at'=>null]);
            AuditEvent::record('social_media.page.connected',$request->user(),$request);
        });
        return redirect()->route('dashboard.social-media.pages')->with('status','Telegram Group connected.');
    }
}
