<?php
/** CI-only, disposable MySQL fixture and two-connection row-lock probe. */
declare(strict_types=1);

use App\Models\{ShortLink, SocialMediaPost, User};
use App\Support\SocialMedia\{PostLinkShortener, ShortLinkService};
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (getenv('GITHUB_ACTIONS') !== 'true'
    || getenv('SMM55_ISOLATED') !== '1'
    || !app()->environment('testing')
    || config('app.url') !== 'http://127.0.0.1:8098'
    || config('database.default') !== 'mysql'
    || config('database.connections.mysql.database') !== 'bambodia_smm55_qa'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || config('social_media.live_publishing_enabled') !== false
    || User::query()->exists()) {
    throw new RuntimeException('BLOCKED: requires empty disposable CI MySQL and disabled live publishing.');
}

$actor = User::create(['name'=>'Short Links QA','username'=>'short_links_ci',
    'email'=>'short-links-ci@example.test','role'=>'super_admin','locale'=>'en',
    'password'=>'ShortLinksIsolated123!']);
$link = app(ShortLinkService::class)->create($actor, 'https://bambodia.com/product?ref=browser-fixture');
$post = SocialMediaPost::create(['created_by'=>$actor->id, 'body'=>$link->publicUrl(),
    'page_ids'=>[], 'status'=>'draft', 'version'=>1]);

// Two actual independent MySQL sessions: the same readiness lock used during
// approval must prevent an availability writer until the transaction ends.
config(['database.connections.smm55_competitor'=>config('database.connections.mysql')]);
$other = DB::connection('smm55_competitor');
$other->statement('SET SESSION innodb_lock_wait_timeout = 1');
DB::beginTransaction();
try {
    if (!app(PostLinkShortener::class)->readyForPublication($post, true)) {
        throw new RuntimeException('Approval readiness unexpectedly rejected fixture.');
    }
    $blocked = false;
    try {
        $other->table('short_links')->where('id', $link->id)->update(['is_active'=>false]);
    } catch (QueryException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1205) {
            throw $error;
        }
        $blocked = true;
    }
    if (!$blocked) {
        throw new RuntimeException('Competing availability write was not blocked.');
    }
} finally {
    DB::rollBack();
}
if (!$link->fresh()->is_active) {
    throw new RuntimeException('Protected link changed unexpectedly.');
}
// Show the second connection can actually write after release, without
// altering the protected fixture: use a separate never-shared link.
$unused = app(ShortLinkService::class)->create($actor, 'https://bambodia.com/project?ref=lock-fixture');
if ($other->table('short_links')->where('id',$unused->id)->update(['is_active'=>false]) !== 1) {
    throw new RuntimeException('Independent availability writer was not functional.');
}
$other->table('short_links')->where('id',$unused->id)->update(['is_active'=>true]);
DB::disconnect('smm55_competitor');
echo "PASS: two-session MySQL approval row lock blocks competing availability write\n";

for ($i=1; $i<=12; $i++) {
    $fixture=app(ShortLinkService::class)->create($actor, 'https://bambodia.com/product?ref=table-page-'.$i, $i%2===0);
    if($i===1)$fixture->update(['is_active'=>false]);
}
echo "PASS: 14 owner-scoped links seeded for pagination\n";
