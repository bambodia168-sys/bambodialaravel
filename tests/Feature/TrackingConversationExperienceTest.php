<?php

namespace Tests\Feature;

use App\Models\CommercePaymentMethod;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\ServiceInquiry;
use App\Models\TrackingOneTimeNote;
use App\Models\User;
use App\Support\VaultMalwareScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TrackingConversationExperienceTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        return User::query()->create([
            'name' => ucfirst($role).' '.Str::random(5),
            'email' => Str::uuid().'@example.test',
            'password' => 'Str0ngExamplePassword!',
            'role' => $role,
        ]);
    }

    private function workspace(): array
    {
        $buyer = $this->account('customer');
        $creator = $this->account('freelancer');
        $listing = MarketplaceListing::query()->create([
            'user_id' => $creator->id, 'type' => 'freelance',
            'title' => 'Private conversation workspace',
            'description' => 'Verified purchase for chat security tests.',
            'status' => 'published', 'price' => '150.00', 'currency' => 'USD',
        ]);
        $method = CommercePaymentMethod::query()->firstOrCreate(
            ['name'=>'Tracking chat payment'],['available'=>true]
        );
        $order = MarketplaceOrder::query()->create([
            'number'=>(string)Str::uuid(), 'request_key'=>(string)Str::uuid(),
            'buyer_id'=>$buyer->id,'seller_id'=>$creator->id,
            'marketplace_listing_id'=>$listing->id,'listing_title'=>$listing->title,
            'buyer_name'=>$buyer->name,'seller_name'=>$creator->name,
            'total'=>'150.00','currency'=>'USD','status'=>'completed','completed_at'=>now(),
        ]);
        $order->payments()->create([
            'number'=>(string)Str::uuid(),'commerce_payment_method_id'=>$method->id,
            'method_name'=>$method->name,'provider'=>'bank_transfer',
            'status'=>'paid','live_mode'=>true,
            'settlement_reference'=>'TRACKING-CHAT-'.$order->id,
        ]);
        $inquiry = $order->serviceInquiry()->create([
            'marketplace_listing_id'=>$listing->id,'client_id'=>$buyer->id,
            'creator_id'=>$creator->id,'subject'=>$listing->title,
            'status'=>'open','currency'=>'USD',
        ]);
        return [$buyer,$creator,$order,$inquiry];
    }

    public function test_conversation_is_first_below_progress_and_rich_composer_has_private_attachment_controls(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order]=$this->workspace();
        $html=$this->actingAs($creator)->get(route('tracking.orders.show',$order->reference()))
            ->assertOk()->assertSee('data-tracking-chat-form',false)
            ->assertSee('data-ticket-editor',false)
            ->assertSee('data-chat-attach-button',false)
            ->assertSee('One-time handover')
            ->assertSee('tracking-conversation.js')
            ->getContent();
        $this->assertTrue(strpos($html,'id="tracking-conversation"') <
            strpos($html,'id="tracking-tasks-title"'));
        $this->assertTrue(strpos($html,'id="tracking-conversation"') <
            strpos($html,'id="tracking-delivery"'));
        $this->actingAs($buyer)->get(route('tracking.orders.show',$order->reference()))
            ->assertOk()->assertSee('data-tracking-chat-form',false);
    }

    public function test_ajax_message_returns_rendered_bubble_without_flash_and_old_conversations_still_work(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order,$inquiry]=$this->workspace();
        $url=route('tracking.conversation.send',$order->reference());
        $response=$this->actingAs($creator)->postJson($url,[
            'message'=>'<p><strong>Project is underway.</strong> Please review the plan.</p>',
        ])->assertCreated()->assertJsonStructure(['message','id','total']);
        $this->assertStringContainsString('tracking-chat-item is-own',$response->json('message'));
        $this->assertStringContainsString('aria-label="Your message"',$response->json('message'));
        $this->assertStringContainsString('tracking-chat-footer',$response->json('message'));
        $this->assertStringContainsString('<strong>Project is underway.</strong>',$response->json('message'));
        $this->assertSame(1,DB::table('service_inquiry_messages')->where('content_format','html')->count());
        $this->assertEmpty(session('status'));
        $poll=$this->actingAs($buyer)->getJson(route('tracking.conversation.messages',$order->reference()).'?after=0')
            ->assertOk()->assertJsonPath('total',1);
        $this->assertStringContainsString('Project is underway',$poll->json('html'));
        $this->assertStringContainsString('tracking-chat-item is-other',$poll->json('html'));
        $this->assertStringContainsString('Creator message from',$poll->json('html'));
        $this->assertStringContainsString('tracking-chat-footer',$poll->json('html'));

        $creatorHtml = $this->actingAs($creator)->get(route('tracking.orders.show',$order->reference()))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-chat-count>1</span>', $creatorHtml);
        $this->assertStringContainsString('data-chat-count-label>message</span>', $creatorHtml);
        $this->assertStringNotContainsString('data-chat-count-label>messages</span>', $creatorHtml);
        $this->actingAs($buyer)->get(route('inquiries.show',$inquiry))->assertOk()
            ->assertSee('Project is underway');
        $this->actingAs($creator)->postJson($url,[
            'message'=>'<script>alert("unsafe")</script><p>Safe content</p>',
        ])->assertCreated();
        $this->get(route('tracking.orders.show',$order->reference()))->assertOk()
            ->assertDontSee('<script>alert',false)->assertSee('Safe content');
    }

    public function test_named_topics_are_private_isolated_and_archived_without_losing_history(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order,$inquiry]=$this->workspace();
        [$otherBuyer,$otherCreator,$otherOrder]=$this->workspace();
        $ref=$order->reference();
        $directory=route('tracking.conversation.topics',$ref);
        $send=route('tracking.conversation.send',$ref);
        $poll=route('tracking.conversation.messages',$ref);
        $legacy=$inquiry->messages()->create(['sender_id'=>$buyer->id,'body'=>'Legacy project record']);
        $topic=$this->actingAs($creator)->postJson($directory,['title'=>'Design feedback'])->assertCreated()->json('id');
        $second=$this->actingAs($buyer)->postJson($directory,['title'=>'Delivery questions'])->assertCreated()->json('id');
        $this->getJson($directory)->assertOk()->assertJsonCount(3,'topics');
        $this->postJson($send,['topic'=>$topic,'message'=>'Design topic only'])->assertCreated()->assertJsonPath('total',1);
        $record=$this->postJson($send,['topic'=>$second,'message'=>'Delivery topic only'])->assertCreated()->json('id');
        $this->postJson($send,['message'=>'General topic only'])->assertCreated()->assertJsonPath('total',2);
        $general=$this->getJson($poll)->assertOk()->assertJsonPath('total',2);
        $this->assertStringContainsString('Legacy project record',$general->json('html'));
        $this->assertStringNotContainsString('Design topic only',$general->json('html'));
        $design=$this->getJson($poll.'?topic='.$topic)->assertOk()->assertJsonPath('total',1);
        $this->assertStringContainsString('Design topic only',$design->json('html'));
        $this->assertStringNotContainsString('Delivery topic only',$design->json('html'));
        $this->get(route('inquiries.show',$inquiry))->assertOk()->assertDontSee('Design topic only')->assertSee('General topic only');
        $this->patchJson($directory.'/'.$topic,['title'=>'Other participant cannot rename'])->assertNotFound();
        $this->patchJson(route('tracking.conversation.update',[$ref,$record]),['message'=>'Edited delivery','revision'=>0])
            ->assertOk()->assertJsonPath('total',1);
        $this->actingAs($creator)->patchJson($directory.'/'.$topic,['title'=>'Design review','archived'=>true])->assertOk();
        $this->getJson($poll.'?topic='.$topic)->assertOk()->assertJsonPath('archived',true)->assertJsonPath('total',1);
        $this->postJson($send,['topic'=>$topic,'message'=>'Blocked archived message'])->assertConflict();
        $this->patchJson($directory.'/'.$topic,['archived'=>false])->assertOk();
        $this->postJson($send,['topic'=>$topic,'message'=>'Restored conversation'])->assertCreated()->assertJsonPath('total',2);
        $this->actingAs($otherBuyer)->getJson($directory)->assertNotFound();
        $foreign=route('tracking.conversation.messages',$otherOrder->reference()).'?topic='.$topic;
        $this->getJson($foreign)->assertNotFound();
        $this->postJson(route('tracking.conversation.send',$otherOrder->reference()),['topic'=>$topic,'message'=>'Cross-order topic'])->assertNotFound();
        $this->actingAs($this->account('admin'))->getJson($directory)->assertNotFound();
        $this->assertDatabaseHas('service_inquiry_messages',['id'=>$legacy->id,'tracking_topic_id'=>null,'body'=>'Legacy project record']);
    }

    public function test_chat_polling_has_a_separate_bounded_budget_from_mutations(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order]=$this->workspace();
        $ref=$order->reference();
        $directory=route('tracking.conversation.topics',$ref);
        $poll=route('tracking.conversation.messages',$ref);
        $send=route('tracking.conversation.send',$ref);
        $this->actingAs($creator);
        // Multi-window polling and directory reads cannot consume the 20/minute write budget.
        for ($i=0; $i<12; $i++) {
            $this->getJson($poll.'?after=0')->assertOk();
            $this->getJson($directory)->assertOk();
        }
        $topic=$this->postJson($directory,['title'=>'Independent read budget'])->assertCreated()->json('id');
        $this->postJson($send,['topic'=>$topic,'message'=>'Still able to send'])->assertCreated();
        for ($i=0; $i<18; $i++) {
            $this->postJson($send,['topic'=>'invalid','message'=>'Invalid request'])->assertUnprocessable();
        }
        $this->postJson($send,['topic'=>$topic,'message'=>'Limit remains enforced'])->assertTooManyRequests();
        $this->getJson($poll.'?topic='.$topic)->assertOk()->assertJsonPath('total',1);
    }

    public function test_sender_can_edit_withdraw_and_manage_attachments_without_altering_legacy_records(): void
    {
        config(['commerce.enabled'=>true]);
        Storage::fake('local');
        app()->instance(VaultMalwareScanner::class,new class extends VaultMalwareScanner {
            public function scanFile(string $absoluteFile): array { return ['status'=>'clean','note'=>'Clean isolated fixture']; }
        });
        [$buyer,$creator,$order,$inquiry]=$this->workspace();
        $legacy=$inquiry->messages()->create(['sender_id'=>$creator->id,'body'=>'Original project requirements']);
        $ref=$order->reference();
        $send=route('tracking.conversation.send',$ref);
        $record=$this->actingAs($creator)->withHeaders(['Accept'=>'application/json'])
            ->post($send,['message'=>'A new private update','attachments'=>[UploadedFile::fake()->image('first.png')]])
            ->assertCreated()->json('id');
        $old=DB::table('tracking_message_attachments')->where('service_inquiry_message_id',$record)->first();
        $edit=route('tracking.conversation.update',[$ref,$record]);
        $legacyEdit=route('tracking.conversation.update',[$ref,$legacy->id]);
        $this->patchJson($legacyEdit,['revision'=>0,'message'=>'Do not overwrite'])->assertNotFound();
        $this->actingAs($buyer)->patchJson($edit,['revision'=>0,'message'=>'Cannot edit another sender'])->assertNotFound();
        $this->deleteJson(route('tracking.conversation.withdraw',[$ref,$record]),['revision'=>0])->assertNotFound();
        $this->actingAs($creator)->post($edit,['_method'=>'PATCH','revision'=>0,'message'=>'<p><strong>Revised update</strong></p>',
            'remove_attachments'=>[$old->public_id],'attachments'=>[UploadedFile::fake()->image('replacement.png')]])
            ->assertOk()->assertJsonPath('id',$record);
        $this->assertDatabaseHas('service_inquiry_messages',['id'=>$record,'tracking_revision'=>1,'tracking_managed'=>true]);
        $this->assertDatabaseMissing('tracking_message_attachments',['public_id'=>$old->public_id]);
        Storage::disk('local')->assertMissing($old->storage_path);
        $replacement=DB::table('tracking_message_attachments')->where('service_inquiry_message_id',$record)->sole();
        Storage::disk('local')->assertExists($replacement->storage_path);
        $this->patchJson($edit,['revision'=>0,'message'=>'Stale edit'])->assertConflict();
        $this->actingAs($buyer)->getJson(route('tracking.conversation.messages',$ref).'?after='.$record.'&known['.$record.']=0')
            ->assertOk()->assertJsonPath('html','')->assertJsonPath('total',2)
            ->assertJsonStructure(['changes']);
        $update=$this->getJson(route('tracking.conversation.messages',$ref).'?after='.$record.'&known['.$record.']=0')->json('changes');
        $this->assertStringContainsString('Revised update',$update);
        $this->assertStringNotContainsString('data-chat-edit-source',$update);
        $this->get(route('tracking.conversation.attachment',[$ref,$old->public_id]))->assertNotFound();
        $this->get(route('tracking.conversation.attachment',[$ref,$replacement->public_id]))->assertOk();
        $this->actingAs($creator)->deleteJson(route('tracking.conversation.withdraw',[$ref,$record]),['revision'=>1])
            ->assertOk()->assertJsonPath('id',$record);
        $this->assertDatabaseHas('service_inquiry_messages',['id'=>$record,'body'=>'[Message withdrawn]','tracking_revision'=>2]);
        $this->assertDatabaseHas('service_inquiry_messages',['id'=>$legacy->id,'body'=>'Original project requirements']);
        Storage::disk('local')->assertMissing($replacement->storage_path);
        $this->actingAs($buyer)->get(route('tracking.conversation.attachment',[$ref,$replacement->public_id]))->assertNotFound();
        $changes=$this->getJson(route('tracking.conversation.messages',$ref).'?after='.$record.'&known['.$record.']=1')->assertOk()->json('changes');
        $this->assertStringContainsString('Message withdrawn',$changes);
        $this->assertStringNotContainsString('Revised update',$changes);
        $this->actingAs($this->account('admin'))->getJson(route('tracking.conversation.messages',$ref))->assertNotFound();
        $this->actingAs($creator)->patchJson($edit,['revision'=>2,'message'=>'Cannot resurrect'])->assertConflict();
    }

    public function test_private_message_attachments_are_scanned_and_order_scoped(): void
    {
        config(['commerce.enabled'=>true]);
        Storage::fake('local');
        app()->instance(VaultMalwareScanner::class,new class extends VaultMalwareScanner {
            public function scanFile(string $absoluteFile): array
            {
                return ['status'=>'clean','note'=>'Clean test fixture'];
            }
        });
        [$buyer,$creator,$order]=$this->workspace();
        $file=UploadedFile::fake()->image('proof.png');
        $this->actingAs($creator)->withHeaders(['Accept'=>'application/json'])
            ->post(route('tracking.conversation.send',$order->reference()),[
                'message'=>'<p>Reference image attached.</p>',
                'attachments'=>[$file],
            ])->assertCreated();
        $attachment=DB::table('tracking_message_attachments')->sole();
        $this->assertSame('clean',$attachment->scan_status);
        $this->assertNotEmpty($attachment->sha256);
        $download=route('tracking.conversation.attachment',[$order->reference(),$attachment->public_id]);
        $this->actingAs($buyer)->get($download)->assertOk();
        $this->actingAs($this->account('customer'))->get($download)->assertNotFound();
    }

    public function test_scanner_failure_prevents_message_and_attachment_storage(): void
    {
        config(['commerce.enabled'=>true]);
        Storage::fake('local');
        app()->instance(VaultMalwareScanner::class,new class extends VaultMalwareScanner {
            public function scanFile(string $absoluteFile): array
            {
                return ['status'=>'error','note'=>'No test scanner'];
            }
        });
        [$buyer,$creator,$order]=$this->workspace();
        $this->actingAs($creator)->withHeaders(['Accept'=>'application/json'])
            ->post(route('tracking.conversation.send',$order->reference()),[
                'message'=>'<p>Message must fail with unsafe file.</p>',
                'attachments'=>[UploadedFile::fake()->image('bad.png')],
            ])->assertUnprocessable();
        $this->assertDatabaseCount('service_inquiry_messages',0);
        $this->assertDatabaseCount('tracking_message_attachments',0);
    }

    public function test_one_time_handover_is_encrypted_restricted_and_consumed_once(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order]=$this->workspace();
        $secret='One-time review instructions 789';
        $url=route('tracking.one-time.share',$order->reference());
        $this->actingAs($creator)->postJson($url,[
            'label'=>'Review instructions','content'=>$secret,
        ])->assertCreated()->assertJsonStructure(['note','id']);
        $record=TrackingOneTimeNote::query()->sole();
        $this->assertNotSame($secret,$record->ciphertext);
        $this->actingAs($creator)->get(route('tracking.orders.show',$order->reference()))
            ->assertOk()->assertDontSee($secret);
        $open=route('tracking.one-time.open',[$order->reference(),$record->public_id]);
        $this->actingAs($creator)->postJson($open)->assertNotFound();
        $this->actingAs($this->account('customer'))->postJson($open)->assertNotFound();
        $this->actingAs($buyer)->postJson($open)->assertOk()->assertJsonPath('content',$secret);
        $this->postJson($open)->assertStatus(410);
        $record->refresh();
        $this->assertNull($record->ciphertext);
        $this->assertNotNull($record->opened_at);
        $this->get(route('tracking.orders.show',$order->reference()))->assertOk()->assertDontSee($secret);
    }

    public function test_one_time_revocation_and_unpaid_order_access_are_enforced(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order]=$this->workspace();
        $this->actingAs($buyer)->postJson(route('tracking.one-time.share',$order->reference()),[
            'label'=>'Final handover','content'=>'One-use information',
        ])->assertCreated();
        $record=TrackingOneTimeNote::query()->sole();
        $revoke=route('tracking.one-time.revoke',[$order->reference(),$record->public_id]);
        $this->actingAs($creator)->postJson($revoke)->assertNotFound();
        $this->actingAs($buyer)->postJson($revoke)->assertOk()->assertJsonPath('revoked',true);
        $this->assertNull($record->fresh()->ciphertext);
        $this->actingAs($creator)->postJson(route('tracking.one-time.open',[$order->reference(),$record->public_id]))
            ->assertStatus(410);
        $order->payments()->update(['status'=>'pending']);
        $this->getJson(route('tracking.conversation.messages',$order->reference()))->assertNotFound();
        $this->postJson(route('tracking.conversation.send',$order->reference()),[
            'message'=>'Cannot message an unpaid order',
        ])->assertNotFound();
    }
    public function test_youtube_only_embed_sends_without_text_and_uses_playable_referrer_policy(): void
    {
        config(['commerce.enabled' => true]);
        [$buyer, $creator, $order] = $this->workspace();
        $videoId = 'p2UE5ZVUcQc';
        $response = $this->actingAs($creator)->postJson(
            route('tracking.conversation.send', $order->reference()), [
                'message' => '<p><iframe src="https://www.youtube-nocookie.com/embed/'.$videoId.'"></iframe></p>',
            ]
        )->assertCreated()->assertJsonPath('total', 1);

        $markup = $response->json('message');
        $this->assertStringContainsString('/embed/'.$videoId, $markup);
        $this->assertStringContainsString('referrerpolicy="strict-origin-when-cross-origin"', $markup);
        $this->assertStringContainsString('Watch on YouTube', $markup);
        $this->assertStringNotContainsString('referrerpolicy="no-referrer"', $markup);
        $this->assertDatabaseHas('service_inquiry_messages', ['content_format' => 'html']);

        $customer = $this->actingAs($buyer)->get(
            route('tracking.orders.show', $order->reference())
        )->assertOk()->getContent();
        $this->assertStringContainsString('tracking-chat-item is-other', $customer);
        $this->assertStringContainsString('/embed/'.$videoId, $customer);
        $this->assertStringContainsString('Watch on YouTube', $customer);
    }

    public function test_pasted_youtube_watch_link_and_old_plain_links_show_video_previews(): void
    {
        config(['commerce.enabled' => true]);
        [$buyer, $creator, $order, $inquiry] = $this->workspace();

        $response = $this->actingAs($creator)->postJson(
            route('tracking.conversation.send', $order->reference()), [
                'message' => '<p>https://www.youtube.com/watch?v=p2UE5ZVUcQc</p>',
            ]
        )->assertCreated();
        $this->assertStringContainsString(
            'tracking-youtube-card', $response->json('message')
        );
        $this->assertStringContainsString(
            'https://www.youtube-nocookie.com/embed/p2UE5ZVUcQc',
            $response->json('message')
        );

        // Preserve previously stored plain inquiry messages: no rewrite needed.
        $inquiry->messages()->create([
            'sender_id' => $buyer->id,
            'body' => 'Please review https://youtu.be/M7lc1UVf-VE',
        ]);
        $html = $this->actingAs($creator)->get(
            route('tracking.orders.show', $order->reference())
        )->assertOk()->getContent();
        $this->assertStringContainsString(
            'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE', $html
        );
        $this->assertStringContainsString('Watch on YouTube', $html);
    }

    public function test_youtube_only_rejects_untrusted_iframe_origins_and_invalid_ids(): void
    {
        config(['commerce.enabled' => true]);
        [$buyer, $creator, $order] = $this->workspace();
        $route = route('tracking.conversation.send', $order->reference());

        $this->actingAs($creator)->postJson($route, [
            'message' => '<iframe src="https://youtube.com.evil.example/embed/p2UE5ZVUcQc"></iframe>',
        ])->assertUnprocessable();

        $this->postJson($route, [
            'message' => '<iframe src="javascript:alert(1)"></iframe>',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('service_inquiry_messages', 0);

        $this->assertNull(\App\Support\TrackingYouTubeContent::videoId(
            'https://www.youtube.com.evil.example/watch?v=p2UE5ZVUcQc'
        ));
        $this->assertNull(\App\Support\TrackingYouTubeContent::videoId(
            'https://youtu.be/not-a-valid-video-id'
        ));
        foreach ([
            'https://www.youtube.com/watch?v=p2UE5ZVUcQc',
            'https://youtu.be/p2UE5ZVUcQc',
            'https://www.youtube.com/shorts/p2UE5ZVUcQc',
            'https://www.youtube.com/live/p2UE5ZVUcQc',
            'https://www.youtube-nocookie.com/embed/p2UE5ZVUcQc',
        ] as $url) {
            $this->assertSame('p2UE5ZVUcQc',
                \App\Support\TrackingYouTubeContent::videoId($url));
        }
    }

}

