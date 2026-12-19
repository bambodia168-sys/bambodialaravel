<?php

namespace Tests\Feature;

use App\Models\LicenseDefinition;
use App\Models\MarketplaceListing;
use App\Models\MediaAsset;
use App\Models\ProductDownloadEvent;
use App\Models\ProductEntitlement;
use App\Models\ProductFileVersion;
use App\Models\User;
use App\Support\VaultMalwareScanner;
use App\Support\ProductLicenseLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ProductVaultFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;
    private User $reviewer;
    private User $superAdmin;
    private User $customer;
    private User $stranger;
    private MarketplaceListing $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // Repeated scanner endpoint calls in one test exercise business rules,
        // not the live HTTP rate limiter.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        // Test-only scanner double: production always requires real ClamAV.
        $this->app->instance(VaultMalwareScanner::class,new class extends VaultMalwareScanner {
            public function scanFile(string $absoluteFile): array
            {
                return [
                    'status'=>'clean','engine'=>'ClamAV 1.4.0 (unit-test double)',
                    'note'=>'Test-only deterministic clean result, not external malware acceptance.',
                ];
            }
        });
        $this->creator = $this->account('freelancer');
        $this->reviewer = $this->account('admin');
        $this->superAdmin = $this->account('super_admin');
        $this->customer = $this->account('customer');
        $this->stranger = $this->account('customer');
        $this->product = $this->publishedProduct();
    }

    private function account(string $role): User
    {
        return User::query()->create([
            'name' => 'Vault '.$role,
            'email' => uniqid('vault'.$role, true).'@example.test',
            'password' => 'AComplexPassword123!',
            'role' => $role,
        ]);
    }

    private function publishedProduct(): MarketplaceListing
    {
        $license = LicenseDefinition::query()->create([
            'code' => 'VAULT_REGULAR',
            'name' => 'Original Artifact License',
            'version' => '1.0.0',
            'permissions' => str_repeat('Permission for individual internal use. ', 2),
            'restrictions' => str_repeat('No redistribution or sublicensing permitted. ', 2),
            'status' => 'active',
            'published_at' => now(),
            'created_by' => $this->superAdmin->id,
        ]);

        $imagePath = 'marketplace/previews/'.$this->creator->id.'/cover.png';
        Storage::disk('local')->put($imagePath, 'fake image fixture in private storage');
        $image = MediaAsset::query()->create([
            'user_id' => $this->creator->id,
            'original_name' => 'cover.png',
            'storage_path' => $imagePath,
            'mime_type' => 'image/png',
            'bytes' => 36,
            'width' => 1,
            'height' => 1,
            'alt_text' => 'Original creator cover preview',
            'rights_basis' => 'owned',
            'rights_holder' => $this->creator->name,
            'review_status' => 'approved',
            'reviewed_by' => $this->reviewer->id,
            'reviewed_at' => now(),
        ]);

        return MarketplaceListing::query()->create([
            'user_id' => $this->creator->id,
            'type' => 'product',
            'title' => 'Licensed Software Template',
            'description' => str_repeat('An original licensed application template. ', 2),
            'license_definition_id' => $license->id,
            'cover_media_id' => $image->id,
            'status' => 'published',
        ]);
    }

    private function zip(array $entries = ['README.txt' => 'Original source and instructions.']): UploadedFile
    {
        $temp = tempnam(sys_get_temp_dir(), 'bambodia-zip-');
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        foreach ($entries as $name => $content) {
            $this->assertTrue($zip->addFromString($name, $content));
        }
        $this->assertTrue($zip->close());
        $content = file_get_contents($temp);
        unlink($temp);

        return UploadedFile::fake()->createWithContent('source.zip', $content);
    }

    private function upload(string $version = '1.0.0'): ProductFileVersion
    {
        $this->actingAs($this->creator)->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => $version,
            'release_notes' => 'A complete release containing licensed source files.',
            'artifact' => $this->zip(),
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertRedirect(route('studio.vault.index', $this->product));

        return ProductFileVersion::query()->where('version', $version)->firstOrFail();
    }

    private function approve(ProductFileVersion $version): void
    {
        $this->actingAs($this->reviewer)->post('/dashboard/file-vault/'.$version->id.'/scan')
            ->assertRedirect();
        $this->post('/dashboard/file-vault/'.$version->id.'/inspect')
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->post('/dashboard/file-vault/'.$version->id.'/rights', [
            'decision'=>'verified',
            'rights_review_note'=>'I checked the uploader evidence, ownership statement and distribution license for this release.',
            'confirm_rights'=>'1',
        ])->assertRedirect();
        $this->patch('/dashboard/file-vault/'.$version->id, [
            'decision' => 'approved',
            'confirm_review' => '1',
        ])->assertRedirect();
        $this->assertSame('approved', $version->fresh()->status);
    }

    private function grant(ProductFileVersion $version): ProductEntitlement
    {
        $this->actingAs($this->superAdmin)->post('/dashboard/entitlements', [
            'recipient_public_id' => $this->customer->public_id,
            'product_file_version_id' => $version->id,
            'grant_reason' => 'Complimentary review access approved by the project owner.',
            'expires_days' => '30',
            'confirm_no_payment' => '1',
        ])->assertRedirect();

        return ProductEntitlement::query()->where('user_id', $this->customer->id)
            ->where('product_file_version_id', $version->id)->firstOrFail();
    }

    public function test_resumable_upload_is_private_owner_scoped_and_validates_size_and_offsets(): void
    {
        $root='/studio/products/'.$this->product->id.'/release-uploads';
        $id=(string)\Illuminate\Support\Str::uuid();
        $file=$this->zip(['README.txt'=>'Original source and install instructions.']);
        $contents=file_get_contents($file->getRealPath());
        $metadata=['upload_id'=>$id,'filename'=>'installer.zip','size'=>strlen($contents),'fingerprint'=>hash('sha256',$contents)];
        $this->actingAs($this->creator)->postJson($root,[...$metadata,'size'=>1073741825])->assertUnprocessable();
        $this->postJson($root,[...$metadata,'filename'=>'installer.php'])->assertUnprocessable();
        $this->postJson($root,$metadata)->assertOk()->assertJsonPath('received',0)->assertJsonPath('chunk_bytes',8388608);
        $this->postJson($root,$metadata)->assertOk()->assertJsonPath('received',0);
        $this->actingAs($this->account('freelancer'))->getJson($root.'/'.$id)->assertNotFound();
        $this->actingAs($this->creator)->postJson($root.'/'.$id.'/complete')->assertConflict();
        $this->post($root.'/'.$id.'/chunk',['offset'=>1,'chunk'=>UploadedFile::fake()->createWithContent('blob',$contents)],['Accept'=>'application/json'])->assertConflict();
        $this->post($root.'/'.$id.'/chunk',['offset'=>0,'chunk'=>UploadedFile::fake()->createWithContent('blob','x')],['Accept'=>'application/json'])->assertUnprocessable();
        $this->post($root.'/'.$id.'/chunk',['offset'=>0,'chunk'=>UploadedFile::fake()->createWithContent('blob',$contents)],['Accept'=>'application/json'])->assertOk()->assertJsonPath('received',strlen($contents));
        $this->getJson($root.'/'.$id)->assertOk()->assertJsonPath('received',strlen($contents));
        $this->post($root.'/'.$id.'/chunk',['offset'=>0,'chunk'=>UploadedFile::fake()->createWithContent('blob',$contents)],['Accept'=>'application/json'])->assertConflict();
        $this->postJson($root.'/'.$id.'/complete',[
            'version'=>'0.3.5','target'=>'windows-x64','release_notes'=>'Original release with installation notes.',
            'rights_attested'=>'1','rights_evidence'=>'I created this file and hold authorized original redistribution rights.',
        ])->assertOk()->assertJsonPath('complete',true);
        $release=ProductFileVersion::query()->sole();
        $this->assertSame('windows-x64',$release->target);
        $this->assertSame('pending',$release->status);
        $this->assertSame(hash('sha256',$contents),$release->sha256);
        Storage::disk('local')->assertExists($release->storage_path);
        $this->getJson($root.'/'.$id)->assertNotFound();
        $this->assertDatabaseCount('product_entitlements',0);

        // Same version with independent platform artifact; duplicates remain immutable.
        $form=['version'=>'0.3.5','target'=>'macos-arm64','release_notes'=>'Original release for a different platform.',
            'rights_attested'=>'1','rights_evidence'=>'I own the original distribution rights for this separate platform file.'];
        $this->post(route('studio.vault.store',$this->product),[...$form,'artifact'=>$this->zip()])->assertRedirect();
        $this->post(route('studio.vault.store',$this->product),[...$form,'artifact'=>$this->zip()])->assertSessionHasErrors('version');
        $this->assertDatabaseCount('product_file_versions',2);
    }

    public function test_large_chunked_document_and_background_screening(): void
    {
        $this->withMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $root='/studio/products/'.$this->product->id.'/release-uploads';
        $id=(string)\Illuminate\Support\Str::uuid();
        $this->actingAs($this->creator)->postJson($root,[
            'upload_id'=>$id,'filename'=>'manual.txt','size'=>1073741824,'fingerprint'=>str_repeat('a',64),
        ])->assertOk()->assertJsonPath('size',1073741824);
        $this->deleteJson($root.'/'.$id)->assertOk();
        $id=(string)\Illuminate\Support\Str::uuid();
        $size=26*1048576;
        $line="A documented user instruction and original text fixture.\n";
        $part=substr(str_repeat($line,(int)ceil(8388608/strlen($line))),0,8388608);
        $this->postJson($root,['upload_id'=>$id,'filename'=>'manual.txt','size'=>$size,'fingerprint'=>str_repeat('b',64)])->assertOk();
        $hash=hash_init('sha256');
        for($offset=0;$offset<$size;$offset+=8388608){
            $data=substr($part,0,min(8388608,$size-$offset));
            hash_update($hash,$data);
            $this->post($root.'/'.$id.'/chunk',['offset'=>$offset,'chunk'=>UploadedFile::fake()->createWithContent('blob',$data)],
                ['Accept'=>'application/json'])->assertOk()->assertJsonPath('received',$offset+strlen($data));
        }
        $this->postJson($root.'/'.$id.'/complete',['version'=>'2.0.0','target'=>'universal',
            'release_notes'=>'A large document containing the complete user instructions.',
            'rights_attested'=>'1','rights_evidence'=>'I created this document and hold the original distribution rights.'])->assertOk();
        $release=ProductFileVersion::query()->sole();
        $this->assertSame($size,(int)$release->byte_size);
        $this->assertSame(hash_final($hash),$release->sha256);
        $this->actingAs($this->reviewer)->post('/dashboard/file-vault/'.$release->id.'/scan')->assertRedirect();
        $this->assertSame('pending',$release->fresh()->malware_scan_status);
        $this->post('/dashboard/file-vault/'.$release->id.'/inspect')->assertConflict();
        $this->assertTrue(\App\Support\VaultReleaseScreening::processNext());
        $this->assertSame('clean',$release->fresh()->malware_scan_status);
        $this->post('/dashboard/file-vault/'.$release->id.'/inspect')->assertOk();
        $this->assertFalse(\App\Support\VaultReleaseScreening::processNext());
    }

    public function test_upload_sessions_cancel_and_prune_and_supported_document_signatures(): void
    {
        $root='/studio/products/'.$this->product->id.'/release-uploads';
        $id=(string)\Illuminate\Support\Str::uuid();
        $this->actingAs($this->creator)->postJson($root,[
            'upload_id'=>$id,'filename'=>'document.txt','size'=>1024,'fingerprint'=>str_repeat('a',64),
        ])->assertOk();
        $this->deleteJson($root.'/'.$id)->assertOk();
        $this->getJson($root.'/'.$id)->assertNotFound();
        $id=(string)\Illuminate\Support\Str::uuid();
        $this->postJson($root,['upload_id'=>$id,'filename'=>'document.txt','size'=>1024,'fingerprint'=>str_repeat('a',64)])->assertOk();
        $path=Storage::disk('local')->path('marketplace/upload-sessions/'.$id.'/meta.json');
        $meta=json_decode(file_get_contents($path),true);$meta['expires_at']=time()-60;
        file_put_contents($path,json_encode($meta));
        $this->getJson($root.'/'.$id)->assertStatus(410);
        $this->assertSame(1,\App\Support\ProductReleaseUpload::prune());
        $this->getJson($root.'/'.$id)->assertNotFound();

        $form=['version'=>'1.2.0','release_notes'=>'Original private plain text document release.',
            'rights_attested'=>'1','rights_evidence'=>'Original document authored by this creator and authorized for distribution.'];
        $this->post(route('studio.vault.store',$this->product),[...$form,'artifact'=>UploadedFile::fake()->createWithContent('notes.txt','Plain text fixture. No embedded files.')])->assertRedirect();
        $this->assertSame('txt',ProductFileVersion::query()->sole()->file_type);
        $this->post(route('studio.vault.store',$this->product),[...$form,'version'=>'1.2.1','artifact'=>UploadedFile::fake()->createWithContent('fake.docx','Not an Office container')])->assertSessionHasErrors('artifact');
        $this->assertDatabaseCount('product_file_versions',1);
    }

    public function test_issued_license_rejects_mismatched_typed_definition_but_preserves_legacy_terms(): void
    {
        $release = $this->upload();
        $this->approve($release);
        $entitlement = $this->grant($release);
        $license = ProductLicenseLifecycle::issueManual($entitlement, 'regular', $this->superAdmin,
            'Approved fixture entitlement for the owner.');
        // Earlier unclassified terms remain valid for their originally issued tier.
        $this->assertTrue(ProductLicenseLifecycle::eligible($license->fresh()));
        $definition = $this->product->licenseDefinition;
        $definition->update(['tier'=>'regular']);
        $this->assertTrue(ProductLicenseLifecycle::eligible($license->fresh()));
        // Simulate inconsistent data, not an authorized change to a definition.
        $definition->update(['tier'=>'extended']);
        $this->assertFalse(ProductLicenseLifecycle::eligible($license->fresh()));
    }

    public function test_creator_file_is_private_pending_review_and_immutable(): void
    {
        $version = $this->upload();
        $this->assertSame('pending', $version->status);
        $this->assertSame('zip', $version->file_type);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $version->sha256);
        $this->assertStringStartsWith('marketplace/originals/'.$this->creator->id.'/', $version->storage_path);
        Storage::disk('local')->assertExists($version->storage_path);
        $this->assertSame(hash_file('sha256', Storage::disk('local')->path($version->storage_path)), $version->sha256);

        $this->actingAs($this->creator)->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '1.0.0',
            'release_notes' => 'An attempt to overwrite an original immutable release.',
            'artifact' => $this->zip(),
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertSessionHasErrors('version');
        $this->assertSame(1, ProductFileVersion::count());
        $this->get('/account/downloads')->assertOk()->assertDontSee('source.zip');
    }

    public function test_creator_cannot_upload_to_another_persons_product(): void
    {
        $this->actingAs($this->stranger)->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '1.0.0',
            'release_notes' => 'An unauthorized attempt to replace a licensed file.',
            'artifact' => $this->zip(),
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertForbidden();

        $other = $this->account('freelancer');
        $this->actingAs($other)->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '1.0.0',
            'release_notes' => 'An unauthorized attempt to upload to another creator.',
            'artifact' => $this->zip(),
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertNotFound();
        $this->assertDatabaseCount('product_file_versions', 0);
    }

    public function test_archive_structure_validation_blocks_traversal_and_zip_bombs(): void
    {
        $this->actingAs($this->creator)->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '1.0.0',
            'release_notes' => 'An archive with unsafe traversal path elements.',
            'artifact' => $this->zip(['../unsafe.php' => '<?php echo 1;']),
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertSessionHasErrors('artifact');

        $this->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '1.0.0',
            'release_notes' => 'An archive with excessive expansion from compression.',
            'artifact' => $this->zip(['large.txt' => str_repeat('A', 2 * 1024 * 1024)]),
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertSessionHasErrors('artifact');

        $this->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '1.0.0',
            'release_notes' => 'A disguised script is not an accepted upload type.',
            'artifact' => UploadedFile::fake()->createWithContent('script.php', '<?php echo 1;'),
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertSessionHasErrors('artifact');

        $this->assertDatabaseCount('product_file_versions', 0);
    }

    public function test_release_review_requires_actual_inspection_and_confirmation(): void
    {
        $version = $this->upload();
        $this->actingAs($this->reviewer)->patch('/dashboard/file-vault/'.$version->id, [
            'decision' => 'approved', 'confirm_review' => '1',
        ])->assertStatus(409);
        $this->post('/dashboard/file-vault/'.$version->id.'/inspect')->assertStatus(409);
        $this->post('/dashboard/file-vault/'.$version->id.'/scan')->assertRedirect();
        $this->post('/dashboard/file-vault/'.$version->id.'/inspect')->assertOk();
        $this->post('/dashboard/file-vault/'.$version->id.'/rights', [
            'decision'=>'verified',
            'rights_review_note'=>'Reviewed original source provenance and ownership rights against distribution policy.',
            'confirm_rights'=>'1',
        ])->assertRedirect();
        $this->patch('/dashboard/file-vault/'.$version->id, ['decision' => 'approved'])
            ->assertStatus(409);

        $this->patch('/dashboard/file-vault/'.$version->id, [
            'decision' => 'approved', 'confirm_review' => '1',
        ])->assertRedirect();
        $this->assertSame('approved', $version->fresh()->status);
        $this->assertDatabaseHas('account_notifications', [
            'user_id'=>$this->creator->id,
            'event'=>'vault.version.reviewed',
            'target_path'=>'/studio/products/'.$this->product->id.'/releases',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event'=>'vault.version.approved', 'actor_id'=>$this->reviewer->id,
        ]);
        $this->patch('/dashboard/file-vault/'.$version->id, [
            'decision'=>'approved', 'confirm_review'=>'1',
        ])->assertStatus(409);
        $this->actingAs($this->creator)->get('/account/notifications')
            ->assertOk()->assertSee('Product file release reviewed');
    }

    public function test_only_super_admin_can_issue_non_payment_entitlements(): void
    {
        $version = $this->upload();
        $this->approve($version);

        $this->actingAs($this->reviewer)->post('/dashboard/entitlements', [
            'recipient_public_id' => $this->customer->public_id,
            'product_file_version_id' => $version->id,
            'grant_reason' => 'Manual complimentary license entitlement.',
            'expires_days' => '30',
            'confirm_no_payment' => '1',
        ])->assertForbidden();

        $this->actingAs($this->superAdmin)->post('/dashboard/entitlements', [
            'recipient_public_id' => $this->customer->public_id,
            'product_file_version_id' => $version->id,
            'grant_reason' => 'Manual complimentary license entitlement.',
            'expires_days' => '30',
        ])->assertSessionHasErrors('confirm_no_payment');
        $this->assertDatabaseCount('product_entitlements', 0);

        $entitlement = $this->grant($version);
        $this->assertTrue($entitlement->isActive());
        $this->assertSame($this->superAdmin->id, $entitlement->granted_by);
        $this->assertDatabaseCount('product_entitlements', 1);
    }

    public function test_entitled_customer_downloads_only_their_specific_approved_version(): void
    {
        $version = $this->upload();
        $this->approve($version);
        $entitlement = $this->grant($version);

        $url = route('account.downloads.file', $entitlement);
        $this->actingAs($this->stranger)->get($url)->assertNotFound();
        $this->actingAs($this->creator)->get($url)->assertNotFound();

        $this->actingAs($this->customer)->get($url)
            ->assertOk()
            ->assertDownload('bambodia-'.$this->product->public_id.'-1.0.0.zip')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertDatabaseCount('product_download_events', 1);
        $this->assertDatabaseHas('product_download_events', [
            'user_id' => $this->customer->id,
            'product_entitlement_id' => $entitlement->id,
            'product_file_version_id' => $version->id,
            'sha256' => $version->sha256,
        ]);
        $this->get('/account/downloads')->assertOk()->assertSee('Licensed Software Template');

        $second = $this->upload('1.1.0');
        $second->update(['shared_update'=>true]);
        $this->approve($second);
        $this->assertDatabaseMissing('account_notifications',['user_id'=>$this->customer->id,'event'=>'vault.update.available']);
        $this->actingAs($this->customer)->get(route('account.downloads.version.file',[$entitlement,$second]))->assertNotFound();
        $this->actingAs($this->customer)->get('/account/downloads')->assertDontSee('1.1.0');
    }

    public function test_revocation_expiry_and_disabled_release_block_download(): void
    {
        $version = $this->upload();
        $this->approve($version);
        $entitlement = $this->grant($version);

        $url = route('account.downloads.file', $entitlement);
        $this->actingAs($this->superAdmin)->patch('/dashboard/entitlements/'.$entitlement->id.'/revoke', [
            'revocation_reason' => 'Recipient access revoked after manual review.',
        ])->assertRedirect();
        $this->actingAs($this->customer)->get($url)->assertForbidden();

        $entitlement->update(['status' => 'active', 'revoked_at' => null, 'expires_at' => now()->subMinute()]);
        $this->get($url)->assertForbidden();

        $entitlement->update(['expires_at' => now()->addWeek()]);
        $this->actingAs($this->reviewer)->patch('/dashboard/file-vault/'.$version->id, [
            'decision' => 'disabled',
            'review_note' => 'Source file withdrawn due to a rights review concern.',
        ])->assertRedirect();
        $this->actingAs($this->customer)->get($url)->assertForbidden();
        $this->assertSame(0, ProductDownloadEvent::count());
    }

    public function test_file_tampering_blocks_access_without_recording_a_download(): void
    {
        $version = $this->upload();
        $this->approve($version);
        $entitlement = $this->grant($version);

        Storage::disk('local')->put($version->storage_path, 'corrupted-file-content');
        $this->actingAs($this->customer)->get(route('account.downloads.file', $entitlement))
            ->assertStatus(409);
        $this->assertDatabaseCount('product_download_events', 0);
    }

    public function test_regrant_has_permanent_history_without_duplicate_entitlement(): void
    {
        $version = $this->upload();
        $this->approve($version);
        $entitlement = $this->grant($version);

        $this->actingAs($this->superAdmin)->patch('/dashboard/entitlements/'.$entitlement->id.'/revoke', [
            'revocation_reason' => 'Revocation requested after a manual support review.',
        ])->assertRedirect();

        $this->post('/dashboard/entitlements', [
            'recipient_public_id' => $this->customer->public_id,
            'product_file_version_id' => $version->id,
            'grant_reason' => 'Renewed complimentary access after support confirmation.',
            'expires_days' => '7',
            'confirm_no_payment' => '1',
        ])->assertRedirect();

        $this->assertDatabaseCount('product_entitlements', 1);
        $this->assertDatabaseCount('product_entitlement_actions', 3);
        $this->assertSame(['granted', 'revoked', 'regranted'],
            $entitlement->actions()->reorder('id', 'asc')->pluck('action')->all());
        $this->assertTrue($entitlement->fresh()->isActive());
        $this->actingAs($this->customer)->get(route('account.downloads.file', $entitlement))->assertOk();
        $this->assertDatabaseCount('product_download_events', 1);
    }

    public function test_pdf_and_pptx_uploads_are_private_and_versioned(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('presentation.pdf', "%PDF-1.7\n1 0 obj\n<<>>\nendobj\n%%EOF");
        $this->actingAs($this->creator)->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '2.0.0',
            'release_notes' => 'A PDF presentation document licensed with this product.',
            'artifact' => $pdf,
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertRedirect();
        $this->assertSame('pdf', ProductFileVersion::query()->where('version','2.0.0')->firstOrFail()->file_type);

        $pptxSource = $this->zip([
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>',
            'ppt/presentation.xml' => '<p:presentation xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"/>',
        ]);
        $pptx = UploadedFile::fake()->createWithContent('presentation.pptx',
            file_get_contents($pptxSource->getRealPath()));
        $this->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '2.1.0',
            'release_notes' => 'A presentation package with standard OpenXML file entries.',
            'artifact' => $pptx,
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertRedirect();
        $this->assertSame('pptx', ProductFileVersion::query()->where('version','2.1.0')->firstOrFail()->file_type);
        $this->assertSame(2, ProductFileVersion::query()->where('status','pending')->count());

        $this->post('/studio/products/'.$this->product->id.'/releases', [
            'version' => '2.2.0',
            'release_notes' => 'A spoofed file that has no proper PDF header.',
            'artifact' => UploadedFile::fake()->createWithContent('spoof.pdf', 'NOT_A_PDF'),
            'rights_evidence'=>'I created this release and hold original redistribution rights under the active product license.',
            'rights_attested' => '1',
        ])->assertSessionHasErrors('artifact');
    }

    public function test_customer_cannot_manually_grant_access_or_inspect_admin_originals(): void
    {
        $version = $this->upload();

        $this->actingAs($this->customer)->get('/dashboard/file-vault')->assertForbidden();
        $this->post('/dashboard/file-vault/'.$version->id.'/inspect')->assertForbidden();
        $this->post('/dashboard/entitlements', [
            'recipient_public_id' => $this->customer->public_id,
            'product_file_version_id' => $version->id,
        ])->assertForbidden();

        $this->actingAs($this->superAdmin)->post('/dashboard/entitlements', [
            'recipient_public_id' => $this->customer->public_id,
            'product_file_version_id' => $version->id,
            'grant_reason' => 'Attempted grant before verification.',
            'expires_days' => '30',
            'confirm_no_payment' => '1',
        ])->assertStatus(409);
        $this->assertDatabaseCount('product_entitlements', 0);
    }

    public function test_missing_scanner_fails_closed_and_cannot_be_replaced_by_admin_confirmation(): void
    {
        $version=$this->upload();
        $this->app->forgetInstance(VaultMalwareScanner::class);
        config(['vault.scanner_binary'=>'/missing/clamscan-binary']);
        $this->actingAs($this->reviewer)->post('/dashboard/file-vault/'.$version->id.'/scan')
            ->assertRedirect();

        $this->assertSame('error',$version->fresh()->malware_scan_status);
        $this->assertNull($version->fresh()->malware_scanned_sha256);
        $this->post('/dashboard/file-vault/'.$version->id.'/inspect')->assertStatus(409);
        $this->patch('/dashboard/file-vault/'.$version->id,[
            'decision'=>'approved','confirm_review'=>'1',
        ])->assertStatus(409);
        $this->assertDatabaseHas('audit_events',[
            'event'=>'vault.malware.error','actor_id'=>$this->reviewer->id,
        ]);
    }

    public function test_infected_upload_is_rejected_automatically_without_distribution(): void
    {
        $version=$this->upload();
        $this->app->instance(VaultMalwareScanner::class,new class extends VaultMalwareScanner {
            public function scanFile(string $absoluteFile): array
            {
                return ['status'=>'infected','engine'=>'ClamAV 1.4.0 (test double)',
                    'note'=>'Test-only simulated signature detection'];
            }
        });

        $this->actingAs($this->reviewer)->post('/dashboard/file-vault/'.$version->id.'/scan')
            ->assertRedirect();
        $this->assertSame('rejected',$version->fresh()->status);
        $this->assertSame('infected',$version->fresh()->malware_scan_status);
        $this->post('/dashboard/file-vault/'.$version->id.'/inspect')->assertStatus(409);
        $this->patch('/dashboard/file-vault/'.$version->id,[
            'decision'=>'approved','confirm_review'=>'1',
        ])->assertStatus(409);
        $this->assertDatabaseHas('audit_events',['event'=>'vault.malware.infected']);
        $this->assertDatabaseHas('account_notifications',[
            'user_id'=>$this->creator->id, 'event'=>'vault.version.reviewed',
            'title'=>'Product file release blocked',
        ]);
    }

    public function test_new_release_requires_documented_rights_verification_after_scanned_inspection(): void
    {
        $version=$this->upload();
        $this->actingAs($this->reviewer)->post('/dashboard/file-vault/'.$version->id.'/scan')
            ->assertRedirect();

        $this->post('/dashboard/file-vault/'.$version->id.'/rights',[
            'decision'=>'verified','confirm_rights'=>'1',
            'rights_review_note'=>'I verified independently that this project had proper distribution rights.',
        ])->assertStatus(409);

        $this->post('/dashboard/file-vault/'.$version->id.'/inspect')->assertOk();

        $this->post('/dashboard/file-vault/'.$version->id.'/rights',[
            'decision'=>'rejected',
            'rights_review_note'=>'The distribution grant is insufficient for commercial source code redistribution.',
        ])->assertRedirect();
        $this->assertSame('rejected',$version->fresh()->rights_review_status);
        $this->patch('/dashboard/file-vault/'.$version->id,[
            'decision'=>'approved','confirm_review'=>'1',
        ])->assertStatus(409);

        $this->post('/dashboard/file-vault/'.$version->id.'/rights',[
            'decision'=>'verified',
            'rights_review_note'=>'The author supplied signed provenance and the license grants redistribution permission.',
            'confirm_rights'=>'1',
        ])->assertRedirect();
        $this->patch('/dashboard/file-vault/'.$version->id,[
            'decision'=>'approved','confirm_review'=>'1',
        ])->assertRedirect();
        $this->assertTrue($version->fresh()->isApproved());
    }

    public function test_clean_approval_is_revoked_on_expired_scanning_or_changed_rights_evidence(): void
    {
        $version=$this->upload();
        $this->approve($version);
        $entitlement=$this->grant($version);

        $url=route('account.downloads.file',$entitlement);
        $this->actingAs($this->customer)->get($url)->assertOk();
        $this->assertDatabaseCount('product_download_events',1);

        $version->update(['malware_scanned_at'=>now()->subDays(40)]);
        $this->get($url)->assertForbidden();
        $this->assertFalse($version->fresh()->isApproved());

        $this->actingAs($this->reviewer)->post('/dashboard/file-vault/'.$version->id.'/scan')
            ->assertRedirect();
        $this->actingAs($this->customer)->get($url)->assertOk();
        $this->assertDatabaseCount('product_download_events',2);

        $this->actingAs($this->creator)->patch(
            '/studio/products/'.$this->product->id.'/releases/'.$version->id.'/rights',[
                'rights_evidence'=>'The original license records were amended, requiring an additional independent review.',
            ])->assertRedirect();
        $this->assertSame('pending',$version->fresh()->rights_review_status);
        $this->actingAs($this->customer)->get($url)->assertForbidden();
        $this->assertDatabaseCount('product_download_events',2);
    }

    public function test_post_approval_threat_detection_disables_existing_granted_entitlements(): void
    {
        $version=$this->upload();
        $this->approve($version);
        $entitlement=$this->grant($version);
        $url=route('account.downloads.file',$entitlement);
        $this->actingAs($this->customer)->get($url)->assertOk();

        $this->app->instance(VaultMalwareScanner::class,new class extends VaultMalwareScanner {
            public function scanFile(string $absoluteFile): array
            {
                return ['status'=>'infected','engine'=>'ClamAV 1.4.0 (test double)',
                    'note'=>'Test-only simulated threat result'];
            }
        });
        $this->actingAs($this->reviewer)->post('/dashboard/file-vault/'.$version->id.'/scan')
            ->assertRedirect();
        $this->assertSame('disabled',$version->fresh()->status);
        $this->actingAs($this->customer)->get($url)->assertForbidden();
        $this->assertDatabaseCount('product_download_events',1);
    }


    public function test_studio_can_prepare_owned_draft_releases_without_publishing_or_granting_access(): void
    {
        $draft=$this->product->replicate();
        $draft->public_id=null;
        $draft->title='Pre-launch studio product';
        $draft->status='draft';
        $draft->save();
        $route=route('studio.vault.index',$draft);
        $this->actingAs($this->creator)->get(route('studio.products.index'))->assertOk()->assertSee($route);
        $this->get($route)->assertOk()->assertSee('Upload new version')->assertSee('Prepare private release files now');
        $values=[
            'version'=>'0.2.0',
            'release_notes'=>'Original draft files and installation documentation.',
            'artifact'=>$this->zip(),
            'rights_evidence'=>'Original software authored by this creator; documented distribution rights apply.',
            'rights_attested'=>'1',
        ];
        $this->post(route('studio.vault.store',$draft),$values)->assertRedirect($route);
        $file=ProductFileVersion::query()->where('marketplace_listing_id',$draft->id)->sole();
        $this->assertSame('pending',$file->status);
        $this->assertSame('pending',$file->malware_scan_status);
        $this->assertSame('pending',$file->rights_review_status);
        Storage::disk('local')->assertExists($file->storage_path);
        $this->assertSame('draft',$draft->fresh()->status);
        $this->assertDatabaseCount('product_entitlements',0);

        // A different creator cannot use the new link or upload path.
        $this->actingAs($this->account('freelancer'))->get($route)->assertNotFound();
        $this->post(route('studio.vault.store',$draft),[...$values,'artifact'=>$this->zip()])->assertNotFound();

        // Draft releases can be screened and rights reviewed, but final approval
        // must still require normal publication and independent review.
        $this->actingAs($this->reviewer)->post('/dashboard/file-vault/'.$file->id.'/scan')->assertRedirect();
        $this->post('/dashboard/file-vault/'.$file->id.'/inspect')->assertOk();
        $this->post('/dashboard/file-vault/'.$file->id.'/rights',[
            'decision'=>'verified',
            'rights_review_note'=>'I checked the uploaded original and the distribution rights documentation.',
            'confirm_rights'=>'1',
        ])->assertRedirect();
        $this->patch('/dashboard/file-vault/'.$file->id,['decision'=>'approved','confirm_review'=>'1'])->assertStatus(409);
        $this->assertSame('pending',$file->fresh()->status);

        $draft->update(['status'=>'pending']);
        $this->actingAs($this->creator)->get($route)->assertOk()->assertDontSee('data-modal-open="upload-release"',false);
        $this->post(route('studio.vault.store',$draft),[...$values,'version'=>'0.3.0','artifact'=>$this->zip()])->assertStatus(409);
        $this->assertDatabaseCount('product_file_versions',1);
        $this->assertDatabaseCount('product_entitlements',0);
    }

    public function test_builder_accepts_a_private_zip_original_for_owned_product_draft_only(): void
    {
        $draft=$this->product->replicate();
        $draft->public_id=null;
        $draft->title='Original Developer ZIP Draft';
        $draft->status='draft';
        $draft->save();

        $values=[
            'version'=>'0.1.0',
            'release_notes'=>'Original draft files, documentation and installation details.',
            'artifact'=>$this->zip(['app/ExampleController.php'=>'<?php echo "test";','README.txt'=>'Original code authored by creator.']),
            'rights_evidence'=>'I authored the full application and grant distribution rights under the approved license.',
            'rights_attested'=>'1',
        ];
        $this->actingAs($this->creator)->post('/builder/products/'.$draft->id.'/files',$values)
            ->assertRedirect('/builder?='.$draft->public_id);
        $file=ProductFileVersion::query()->where('marketplace_listing_id',$draft->id)->firstOrFail();
        $this->assertSame('pending',$file->status);
        $this->assertSame('pending',$file->malware_scan_status);
        $this->assertSame('pending',$file->rights_review_status);
        $this->assertSame('zip',$file->file_type);
        $this->assertDatabaseCount('product_entitlements',0);
        Storage::disk('local')->assertExists($file->storage_path);

        $this->actingAs($this->stranger)->post('/builder/products/'.$draft->id.'/files',[
            ...$values,'artifact'=>$this->zip(),
        ])->assertForbidden();

        $draft->update(['status'=>'published']);
        $this->actingAs($this->creator)->post('/builder/products/'.$draft->id.'/files',[
            ...$values,'artifact'=>$this->zip(),
        ])->assertStatus(409);
    }
}
