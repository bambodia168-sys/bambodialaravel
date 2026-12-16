<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\BambodiaMcpController;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\Mcp\McpAccessGrant;
use App\Support\EmailLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** New integration-only acceptance; no previously accepted test method invoked. */
final class UnifiedCandidateIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_recovered_routes_schema_and_cross_feature_access_in_one_application(): void
    {
        Http::fake([]);
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Storage::fake('public');
        Storage::fake('local');
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('mail.default'));

        // Combined clean migration source order and actual schema, not production ledger.
        $files = array_map(fn ($p) => basename($p, '.php'), glob(database_path('migrations/*.php')));
        sort($files);
        $ran = DB::table('migrations')->orderBy('migration')->pluck('migration')->all();
        $this->assertCount(103, $files);
        $this->assertSame($files, $ran);
        foreach ([
            'license_definitions' => ['permissions_html', 'restrictions_html'],
            'email_templates' => ['body_html'],
            'oauth_clients' => [],
            'marketplace_invoice_snapshots' => [],
            'marketplace_invoice_outbox' => [],
            'media_assets' => [],
            'mcp_social_draft_operations' => [],
            'mcp_social_schedule_operations' => [],
            'mcp_social_schedule_approvals' => [],
            'social_media_posts' => [],
            'email_deliveries' => [],
        ] as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), $table);
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "$table.$column");
            }
        }

        // Exact recovered endpoints and all localized mirrors: same controller,
        // verbs, constraints and authorization middleware as their base route.
        $expect = [
            'jobs.status' => ['JobBoardController@changeStatus', ['PATCH'], ['auth','throttle:15,1']],
            'account.media.create' => ['MediaLibraryController@create', ['GET'], ['auth']],
            'studio.media.create' => ['MediaLibraryController@create', ['GET'], ['auth','role:freelancer,super_admin']],
            'dashboard.media.create' => ['MediaLibraryController@create', ['GET'], ['auth','role:super_admin,admin,staff']],
            'dashboard.email-templates.layout.edit' => ['Dashboard\\EmailLayoutController@edit', ['GET'], ['auth','role:super_admin']],
            'dashboard.email-templates.layout.save' => ['Dashboard\\EmailLayoutController@save', ['POST'], ['auth','role:super_admin','throttle:15,1,email-layout-save:']],
            'dashboard.email-templates.layout.preview' => ['Dashboard\\EmailLayoutController@preview', ['GET','POST'], ['auth','role:super_admin','throttle:30,1,email-layout-preview:']],
            'dashboard.email-templates.layout.reset' => ['Dashboard\\EmailLayoutController@reset', ['DELETE'], ['auth','role:super_admin','throttle:8,1,email-layout-reset:']],
            'dashboard.licenses.destroy' => ['Dashboard\\LicenseManagerController@destroy', ['DELETE'], ['auth','role:super_admin,admin','throttle:10,1']],
        ];
        foreach ($expect as $name => [$action,$verbs,$required]) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertSame('App\\Http\\Controllers\\'.$action, $route->getActionName(), $name);
            $this->assertSame($verbs, array_values(array_diff($route->methods(), ['HEAD'])), $name);
            [$class,$method] = explode('@', $route->getActionName(), 2);
            $this->assertTrue((new \ReflectionMethod($class,$method))->isPublic(), $name);
            foreach ($required as $middleware) {
                $this->assertContains($middleware, $route->gatherMiddleware(), $name);
            }
            foreach (SetLocale::SUPPORTED as $lang) {
                $localized = Route::getRoutes()->getByName("localized.$lang.$name");
                $this->assertNotNull($localized, "$lang.$name");
                $this->assertSame($lang.'/'.$route->uri(), $localized->uri());
                $this->assertSame($route->getActionName(), $localized->getActionName());
                $this->assertSame($verbs, array_values(array_diff($localized->methods(), ['HEAD'])));
                $this->assertSame($route->wheres, $localized->wheres);
                foreach ($required as $middleware) {
                    $this->assertContains($middleware, $localized->gatherMiddleware(), "$lang.$name");
                }
            }
        }
        foreach (['account.invoices.index','studio.invoices.deliver','dashboard.social-media.mcp.approve','developer.oauth.index','developer.mcp.index','social.callback'] as $name) {
            $this->assertNotNull(Route::getRoutes()->getByName($name), $name);
        }

        // Same session: customer media access does not grant Email admin,
        // Social MCP approvals or OAuth connection administration.
        $user = User::create(['name'=>'INT3 customer','email'=>'int3-customer@example.test','password'=>'TestOnly123!','role'=>'customer','locale'=>'en']);
        $user->forceFill(['email_verified_at'=>now(),'account_status'=>'active'])->save();
        $this->actingAs($user);
        $this->get(route('account.media.create'))->assertOk();
        $this->getJson(route('dashboard.email-templates.layout.preview','header'))->assertForbidden();
        $this->postJson(route('dashboard.social-media.mcp.approve'), [])->assertForbidden();
        $this->getJson(route('developer.oauth.index'))->assertForbidden();

        // Preview and integration registry use the same combined app but no
        // tool dispatch, real OAuth issuance, publications or outbound email.
        $admin = User::create(['name'=>'INT3 superadmin','email'=>'int3-admin@example.test','password'=>'TestOnly123!','role'=>'super_admin','locale'=>'en']);
        $admin->forceFill(['email_verified_at'=>now(),'account_status'=>'active'])->save();
        $this->actingAs($admin);
        $preview = $this->get(route('dashboard.email-templates.layout.preview','header'))->assertOk();
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $this->assertDatabaseMissing('site_settings',['key'=>EmailLayout::key('header')]);
        $this->assertDatabaseCount('email_deliveries',0);
        $this->assertDatabaseCount('oauth_access_tokens',0);
        foreach (['registry','read','draft','preview','approval','schedule','change'] as $flag) {
            $this->assertFalse(config('mcp_social.'.$flag.'_enabled'));
        }

        // Test-only in-memory config; never persisted and no real OAuth grant.
        config(['app.url'=>'https://bambodia.com','mcp.production_enabled'=>true,'mcp.production_writes_enabled'=>true,
            'commerce.enabled'=>true,'invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true,
            'mcp_contract_drafts.milestone_writes_enabled'=>true,'mcp_operational_read.enabled'=>true,
            'invoice_lifecycle.mcp_read_enabled'=>true,'invoice_lifecycle.mcp_write_enabled'=>true,
            'invoice_lifecycle.issuance_enabled'=>true,'invoice_lifecycle.billing_identity_approved'=>true,
            'invoice_lifecycle.numbering_reconciled'=>true,'invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.void_enabled'=>true,
            'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        foreach (['registry','read','draft','preview','approval','schedule','change'] as $flag) {
            config(['mcp_social.'.$flag.'_enabled'=>true]);
        }
        $names = function (bool $write) use ($admin) {
            $r = Request::create('https://bambodia.com/mcp','POST',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json'],
                json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/list','params'=>[]],JSON_THROW_ON_ERROR));
            $r->attributes->set('bambodia_api_owner',$admin);
            $r->attributes->set('bambodia_api_token',new McpAccessGrant($write));
            $response = app(BambodiaMcpController::class)->handle($r);
            $this->assertSame(200,$response->getStatusCode());
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            return array_column(json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR)['result']['tools'],'name');
        };
        $expected = ['bambodia_overview',
            'bambodia_list',
            'bambodia_get',
            'bambodia_accounts_summary',
            'bambodia_orders_summary',
            'bambodia_review_queue',
            'bambodia_support_summary',
            'bambodia_notifications_summary',
            'bambodia_email_delivery_summary',
            'bambodia_categories',
            'bambodia_content_summary',
            'bambodia_media_search',
            'bambodia_draft_validate',
            'bambodia_draft_preview',
            'bambodia_draft_duplicate',
            'bambodia_content_metadata',
            'bambodia_media_metadata',
            'bambodia_orders_list',
            'bambodia_order_get',
            'bambodia_transactions_summary',
            'bambodia_receipt_get',
            'bambodia_licenses_list',
            'bambodia_license_get',
            'bambodia_tracking_list',
            'bambodia_tracking_get',
            'bambodia_contracts_list',
            'bambodia_milestones_list',
            'bambodia_tracking_task_create',
            'bambodia_tracking_task_update',
            'bambodia_contract_milestone_create',
            'bambodia_tracking_comment_create',
            'bambodia_invoices_list',
            'bambodia_invoice_get',
            'bambodia_invoices_summary',
            'bambodia_invoice_source_preview',
            'bambodia_invoice_issue_preview',
            'bambodia_invoice_document_get',
            'bambodia_invoice_issue',
            'bambodia_invoice_void',
            'bambodia_contract_milestone_update',
            'bambodia_contract_milestone_delete',
            'bambodia_invoice_draft_create',
            'bambodia_invoice_draft_update',
            'bambodia_invoice_draft_discard',
            'bambodia_analytics',
            'bambodia_draft_media',
            'bambodia_update_own_profile',
            'bambodia_manage_site',
            'bambodia_create_draft',
            'bambodia_update_draft',
            'bambodia_delete_draft',
            'bambodia_review_queue_list',
            'bambodia_review_queue_get',
            'bambodia_support_tickets_list',
            'bambodia_support_ticket_get',
            'bambodia_invoice_pdf_status',
            'bambodia_contract_get',
            'bambodia_social_destinations_list',
            'bambodia_social_posts_list',
            'bambodia_social_post_get',
            'bambodia_social_draft_create',
            'bambodia_social_draft_update',
            'bambodia_social_schedule_preview',
            'bambodia_social_schedule',
            'bambodia_social_bulk_schedule',
            'bambodia_social_reschedule',
            'bambodia_social_cancel_schedule'];
        $this->assertSame($expected, $names(true));
        $read = $names(false);
        $this->assertCount(61, $read);
        foreach (['bambodia_social_draft_create','bambodia_social_schedule','bambodia_social_cancel_schedule'] as $writeOnly) {
            $this->assertNotContains($writeOnly,$read);
        }
        foreach (['email_deliveries','marketplace_invoice_outbox','oauth_access_tokens','social_media_posts','social_media_publications','mcp_social_draft_operations','mcp_social_schedule_operations','mcp_social_schedule_approvals'] as $table) {
            $this->assertDatabaseCount($table,0);
        }
        Http::assertNothingSent();
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }
}
