<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\CommercePaymentMethod;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\ServiceInquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ProjectTrackingManagementTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::query()->create([
            'name' => ucfirst($role).' '.Str::random(5),
            'email' => Str::uuid().'@example.test',
            'password' => 'LongExamplePassw0rd!',
            'role' => $role,
        ]);
    }

    private function verifiedOrder(string $type = 'service'): array
    {
        $buyer = $this->user('customer');
        $seller = $this->user('freelancer');
        $listing = MarketplaceListing::query()->create([
            'user_id' => $seller->id, 'type' => $type,
            'title' => 'Private '.$type.' tracking fixture',
            'description' => 'Legitimate verified buyer and creator fixture.',
            'status' => 'published', 'price' => '85.00', 'currency' => 'USD',
        ]);
        $method = CommercePaymentMethod::query()->firstOrCreate(['name' => 'Tracking test transfer'],
            ['available' => true]);
        $order = MarketplaceOrder::query()->create([
            'number' => (string) Str::uuid(), 'request_key' => (string) Str::uuid(),
            'buyer_id' => $buyer->id, 'seller_id' => $seller->id,
            'marketplace_listing_id' => $listing->id,
            'listing_title' => $listing->title,
            'buyer_name' => $buyer->name, 'seller_name' => $seller->name,
            'total' => '85.00', 'currency' => 'USD',
            'status' => 'completed', 'completed_at' => now(),
        ]);
        $order->payments()->create([
            'number' => (string) Str::uuid(),
            'commerce_payment_method_id' => $method->id,
            'method_name' => $method->name, 'provider' => 'bank_transfer',
            'status' => 'paid', 'live_mode' => true,
            'settlement_reference' => 'TRACKING-'.$order->id,
        ]);
        $inquiry = $order->serviceInquiry()->create([
            'marketplace_listing_id' => $listing->id, 'client_id' => $buyer->id,
            'creator_id' => $seller->id, 'subject' => $listing->title,
            'status' => 'open', 'currency' => 'USD',
        ]);

        return [$buyer, $seller, $order, $inquiry];
    }

    private function grant(User $user, bool $allowed): void
    {
        DB::table('user_permission_overrides')->updateOrInsert(
            ['user_id'=>$user->id,'permission'=>'project_tracking'],
            ['allowed'=>$allowed,'created_at'=>now(),'updated_at'=>now()]
        );
    }

    private function url(MarketplaceOrder $order, string $path = ''): string
    {
        return '/dashboard/tracking/'.$order->reference().$path;
    }

    public function test_admin_and_explicitly_authorized_staff_use_admin_layout_and_verified_projects_only(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order] = $this->verifiedOrder('project');
        [,, $unpaid] = $this->verifiedOrder('service');
        $unpaid->update(['status'=>'awaiting_payment']);
        [,, $mismatched,$inquiry] = $this->verifiedOrder('freelance');
        $inquiry->update(['client_id'=>$buyer->id]);
        $staff = $this->user('staff');
        $admin = $this->user('admin');
        $this->get('/dashboard/tracking')->assertRedirect(route('login'));
        $this->actingAs($buyer)->get('/dashboard/tracking')->assertForbidden();
        $this->actingAs($creator)->get($this->url($order))->assertForbidden();
        $this->actingAs($staff)->get('/dashboard/tracking')->assertForbidden();
        $this->grant($staff,true);
        $this->get('/dashboard/tracking')->assertOk()->assertSee('data-workspace="admin"',false)
            ->assertSee($order->reference())->assertDontSee($unpaid->reference())->assertDontSee($mismatched->reference());
        $this->get($this->url($order))->assertOk()->assertSee('Project notifications')
            ->assertSee('data-workspace="admin"',false)->assertDontSee('Customer &amp; creator messages',false);
        $this->get($this->url($unpaid))->assertNotFound();
        $this->get($this->url($mismatched))->assertNotFound();
        $this->get(route('tracking.orders.show',$order->reference()))->assertNotFound();
        $this->grant($staff,false);
        $this->get('/dashboard/tracking')->assertForbidden();
        $this->actingAs($admin)->get('/dashboard/tracking')->assertOk()->assertSee($order->reference());
        $this->grant($admin,false);
        $this->get('/dashboard/tracking')->assertForbidden();
    }

    public function test_oversight_record_crud_never_duplicates_or_deletes_the_original_order(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order] = $this->verifiedOrder();
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $record = ['state'=>'action_required','priority'=>'high','follow_up_on'=>now()->toDateString(),'note'=>'Internal private follow-up'];
        $url = $this->url($order,'/record');
        $this->post($url,$record)->assertRedirect($this->url($order));
        $this->post($url,$record)->assertConflict();
        $this->assertDatabaseCount('order_tracking_oversight',1);
        $this->get('/dashboard/tracking?filter=followups')->assertOk()->assertSee($order->reference());
        $this->patch($url,array_replace($record,['priority'=>'urgent']))->assertRedirect();
        $this->assertDatabaseHas('order_tracking_oversight',['marketplace_order_id'=>$order->id,'priority'=>'urgent']);
        $this->delete($url)->assertRedirect();
        $this->get('/dashboard/tracking')->assertOk()->assertDontSee($order->reference());
        $this->get('/dashboard/tracking?filter=archived')->assertOk()->assertSee($order->reference());
        $this->patch($url,$record)->assertConflict();
        $this->patch($url.'/restore')->assertRedirect();
        $this->assertDatabaseHas('order_tracking_oversight',['marketplace_order_id'=>$order->id,'archived_at'=>null]);
        $this->assertDatabaseHas('order_tracking_oversight_events',['marketplace_order_id'=>$order->id,'action'=>'record_restored','actor_id'=>$admin->id]);
        $this->assertDatabaseHas('marketplace_orders',['id'=>$order->id,'status'=>'completed']);
        $this->actingAs($buyer)->get(route('tracking.orders.show',$order->reference()))->assertOk()
            ->assertSee('data-workspace="account"',false)->assertDontSee('Internal private follow-up');
        $this->actingAs($creator)->get(route('tracking.orders.show',$order->reference()))->assertOk()
            ->assertSee('data-workspace="creator"',false)->assertDontSee('Internal private follow-up');
    }

    public function test_shared_task_resource_crud_and_notifications_are_scoped_and_audited(): void
    {
        config(['commerce.enabled'=>true]);
        [$buyer,$creator,$order,$inquiry] = $this->verifiedOrder();
        [,, $other] = $this->verifiedOrder();
        $staff=$this->user('staff');
        $this->grant($staff,true);
        $this->actingAs($staff);
        $taskData=['title'=>'Follow up on design review','status'=>'planned','due_on'=>now()->addDays(3)->toDateString()];
        $this->post($this->url($order,'/tasks'),$taskData)->assertRedirect();
        $task=DB::table('order_tracking_tasks')->where('marketplace_order_id',$order->id)->first();
        $this->patch($this->url($other,'/tasks/'.$task->id),$taskData)->assertNotFound();
        $this->patch($this->url($order,'/tasks/'.$task->id),array_replace($taskData,['title'=>'Updated shared checklist','status'=>'completed']))->assertRedirect();
        $resourceData=['kind'=>'repository','title'=>'Shared repository','url'=>'https://example.test/project','status'=>'reference'];
        $this->post($this->url($order,'/resources'),$resourceData)->assertRedirect();
        $resource=DB::table('order_tracking_resources')->where('marketplace_order_id',$order->id)->first();
        $this->patch($this->url($other,'/resources/'.$resource->id),$resourceData)->assertNotFound();
        $this->patch($this->url($order,'/resources/'.$resource->id),array_replace($resourceData,['title'=>'Updated project resource']))->assertRedirect();
        $this->post($this->url($order,'/notifications'),['audience'=>'both','title'=>'Project follow-up','message'=>'Please review the project checklist.'])->assertRedirect();
        foreach ([$buyer,$creator] as $participant) {
            $this->assertDatabaseHas('account_notifications',['user_id'=>$participant->id,'event'=>'order.tracking.staff_notice','title'=>'Project follow-up',
                'target_path'=>route('tracking.orders.show',$order->reference(),false)]);
            $this->actingAs($participant)->get(route('tracking.orders.show',$order->reference()))->assertOk()
                ->assertSee('Updated shared checklist')->assertSee('Updated project resource');
        }
        $this->actingAs($staff)->get($this->url($order))->assertOk()->assertSee('Updated shared checklist')->assertSee('Updated project resource')
            ->assertSee('Project notification sent');
        $inquiry->update(['delivery_status'=>'delivered']);
        $this->patch($this->url($order,'/tasks/'.$task->id),$taskData)->assertConflict();
        $this->delete($this->url($order,'/resources/'.$resource->id))->assertConflict();
        $inquiry->update(['delivery_status'=>'accepted']);
        $this->delete($this->url($order,'/tasks/'.$task->id))->assertConflict();
        $inquiry->update(['delivery_status'=>'revision_requested']);
        $this->delete($this->url($order,'/tasks/'.$task->id))->assertRedirect();
        $this->delete($this->url($order,'/resources/'.$resource->id))->assertRedirect();
        $this->assertDatabaseMissing('order_tracking_tasks',['id'=>$task->id]);
        $this->assertDatabaseMissing('order_tracking_resources',['id'=>$resource->id]);
        $this->assertDatabaseHas('order_tracking_oversight_events',['marketplace_order_id'=>$order->id,'action'=>'notice_sent','audience'=>'both']);
        $this->assertDatabaseHas('audit_events',['actor_id'=>$staff->id,'event'=>'order.tracking.oversight_changed']);
    }

    public function test_api_requires_new_explicit_scopes_and_never_returns_payment_or_conversation(): void
    {
        config(['commerce.enabled'=>true]);
        [,, $order] = $this->verifiedOrder('project');
        $super=$this->user('super_admin');
        [, $old]=ApiToken::issue($super,'Existing listing scope',['listings.read'],7);
        [, $read]=ApiToken::issue($super,'Read projects',['projects.read'],7);
        [, $write]=ApiToken::issue($super,'Write projects',['projects.write'],7);
        $url='/api/v1/project-tracking/'.$order->reference();
        $this->getJson('/api/v1/project-tracking')->assertUnauthorized();
        $this->withToken($old)->getJson($url)->assertForbidden();
        $this->withToken($read)->getJson('/api/v1/project-tracking')->assertOk()->assertJsonPath('data.0.reference',$order->reference());
        $this->getJson($url)->assertOk()->assertJsonPath('data.reference',$order->reference())
            ->assertJsonMissingPath('data.total')->assertJsonMissingPath('data.messages')->assertJsonMissingPath('data.one_time_notes');
        $values=['state'=>'monitoring','priority'=>'normal','note'=>'Integration test'];
        $this->postJson($url.'/record',$values)->assertForbidden();
        $this->withToken($write)->postJson($url.'/record',$values)->assertCreated()->assertJsonPath('data.action','record_created');
        $this->getJson($url)->assertForbidden();
        $this->withToken($read)->getJson($url)->assertOk()->assertJsonPath('data.oversight.note','Integration test');
        $this->withToken($write)->deleteJson($url.'/record')->assertOk();
        $this->assertDatabaseHas('order_tracking_oversight_events',['marketplace_order_id'=>$order->id,'actor_id'=>$super->id,'action'=>'record_archived']);
    }
}
