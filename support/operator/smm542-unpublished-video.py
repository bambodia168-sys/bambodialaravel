#!/usr/bin/env python3
"""SMM.5.4.2 one unpublished LinkedIn asset, no public post or activation."""
import argparse, fcntl, hashlib, json, os, pathlib, re, shutil, stat, subprocess, tempfile

SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
REPORT=pathlib.Path("/var/backups/bambodia-smm542-20261207")
PINS={"config/social_media.php":"d763ac2ca6aab97fff8cf5de72202f31463571bc","app/Support/SocialMedia/VideoPublisher.php":"dad43b545de4553a3ad2433a0f0ab33b5b2bdb54"}
def out(s): print(s,flush=True)
def need(ok,code):
    if not ok: raise RuntimeError(code)
def run(args,timeout=45):
    return subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout)
def blob(data): return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def digest(p): return hashlib.sha256(p.read_bytes()).hexdigest()
def limit_lines(data,pattern):
    # Emit only allowlisted numeric size values; never dump complete configs.
    return sorted(set(re.findall(pattern,data.decode("utf-8","replace"),re.M|re.I)))
def limits():
    fpm="/www/server/php/85/sbin/php-fpm"
    if pathlib.Path(fpm).is_file():
        p=run([fpm,"-i"],30)
        for k,v in limit_lines(p.stdout,r"^\s*(upload_max_filesize|post_max_size|memory_limit)\s*=>\s*([0-9]+[KMG]?|-1)\s*=>"):
            out("FPM_BASE_"+k.upper()+"="+v)
        out("FPM_BASE_INSPECTION="+("PASS" if p.returncode==0 else "REVIEW"))
        p=run([fpm,"-tt","-y","/etc/bambodia/php-fpm.conf"],30)
        for k,v in limit_lines(p.stdout+p.stderr,r"php_(?:admin_)?value\[(upload_max_filesize|post_max_size|memory_limit)\]\s*=\s*([0-9]+[KMG]?|-1)\b"):
            out("FPM_POOL_OVERRIDE_"+k.upper()+"="+v)
        out("FPM_POOL_INSPECTION="+("PASS" if p.returncode==0 else "REVIEW"))
    else:out("FPM_INSPECTION=REVIEW")
    for path in (SITE/".user.ini",SITE/"public/.user.ini"):
        if path.is_file():
            for k,v in limit_lines(path.read_bytes(),r"^\s*(upload_max_filesize|post_max_size|memory_limit)\s*=\s*[\"']?([0-9]+[KMG]?|-1)\b"):
                out("USER_INI_"+("PUBLIC_" if path.parent.name=="public" else "ROOT_")+k.upper()+"="+v)
    nginx="/www/server/nginx/sbin/nginx"
    if not pathlib.Path(nginx).is_file():nginx=shutil.which("nginx")
    if nginx:
        for label,args in [("PUBLIC",[nginx,"-T"]),("GATEWAY",[nginx,"-T","-c","/etc/bambodia/http-gateway.conf"])]:
            p=run(args,30)
            current=""
            found=0
            for line in p.stdout.decode("utf-8","replace").splitlines():
                m=re.match(r"# configuration file (.*):$",line)
                if m:current=m[1]
                if label=="PUBLIC" and not ("bambodia" in current.lower() or current.endswith("/nginx.conf")):continue
                m=re.match(r"\s*client_max_body_size\s+([0-9]+[kKmMgG]?)\s*;",line)
                if m:out("NGINX_"+label+"_BODY_LIMIT="+m[1]+" SOURCE="+current);found+=1
                for k,v in re.findall(r"\b(upload_max_filesize|post_max_size|memory_limit)\s*=\s*([0-9]+[KMG]?|-1)\b",line,re.I):
                    out("NGINX_"+label+"_PHP_OVERRIDE_"+k.upper()+"="+v)
            out("NGINX_"+label+"_CONFIG_INSPECTION="+("PASS" if p.returncode==0 else "REVIEW"))
            if not found:out("NGINX_"+label+"_BODY_LIMIT=NOT_EXPLICITLY_FOUND; CHECK_INHERITANCE_DEFAULT_1M")
    else:out("NGINX_INSPECTION=REVIEW")
    out("UPLOAD_LIMIT_SCOPE=CONFIGURATION_EVIDENCE_ONLY; BROWSER_MULTIPART_ACCEPTANCE_PENDING")

PHP_CODE=r'''
$stage='bootstrap';
function mark($key,$value='PASS'){echo $key.'='.$value.PHP_EOL;}
function need($ok){if(!$ok)throw new \RuntimeException('Rejected');}
function appState(){
    $db=\Illuminate\Support\Facades\DB::class;
    $hashes=[];
    foreach(['social_media_pages','social_media_posts','social_media_attachments','social_media_publications'] as $table)
        $hashes[$table]=hash('sha256',json_encode($db::table($table)->orderBy('id')->get(),JSON_THROW_ON_ERROR));
    $flags=array_map(fn($key)=>config('social_media.'.$key),['enabled','oauth_enabled','live_publishing_enabled','linkedin_member_publishing_enabled','scheduled_publishing_enabled','video_enabled','linkedin_member_video_enabled']);
    return [$flags,$hashes,config('mcp_operational_read.enabled')];
}
function api($token,$version){
    return \Illuminate\Support\Facades\Http::acceptJson()->withToken($token)->withHeaders(['LinkedIn-Version'=>$version,'X-Restli-Protocol-Version'=>'2.0.0'])->connectTimeout(5)->timeout(45)->withOptions(['allow_redirects'=>false]);
}
function poll($token,$version,$asset,$owner){
    for($i=0;$i<6;$i++){
        $r=api($token,$version)->get('https://api.linkedin.com/rest/videos/'.rawurlencode($asset));
        mark('VIDEO_STATUS_HTTP',$r->status());
        if(!$r->successful()){
            if(in_array($r->status(),[400,401,403,404,422],true)){mark('PROCESSING_READINESS','REJECTED');return 1;}
        }else{
            need($r->json('id')===$asset&&$r->json('owner')===$owner);
            mark('ASSET_OWNER_AND_ID');
            $state=$r->json('status');
            if($state==='AVAILABLE'){mark('PROCESSING_READINESS','AVAILABLE');return 0;}
            if($state==='PROCESSING_FAILED'){mark('PROCESSING_READINESS','FAILED');return 1;}
            mark('PROCESSING_READINESS','PENDING');
        }
        if($i<5)sleep(10);
    }
    mark('READ_ONLY_FOLLOW_UP_REQUIRED','YES');
    return 2;
}
$before=null;$exit=1;
try{
    require 'vendor/autoload.php';
    $app=require 'bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $before=appState();
    $stage='flags';
    need($before[0]===[true,true,true,true,true,false,false]&&$before[2]===true);
    mark('VIDEO_FLAGS_DISABLED');
    $stage='local_video';
    $mode=getenv('SMM542_MODE');
    if($mode!=='poll'){
        $file=getenv('SMM542_SAMPLE');
        $size=filesize($file);
        need(is_int($size)&&$size>0&&$size<=min(20*1024*1024,1024*max(1,(int)config('social_media.video_max_kb')))&&hash_equals(getenv('SMM542_SHA'),hash_file('sha256',$file)));
        $probe=new \Symfony\Component\Process\Process(['/usr/bin/ffprobe','-v','error','-protocol_whitelist','file','-f','mov','-show_entries','format=duration:stream=codec_type,codec_name,width,height','-of','json',$file]);
        $probe->setTimeout(15);$probe->mustRun();
        $data=json_decode($probe->getOutput(),true,32,JSON_THROW_ON_ERROR);
        $streams=collect($data['streams']??[]);$video=$streams->where('codec_type','video');$audio=$streams->where('codec_type','audio');$v=$video->first();
        $duration=(float)($data['format']['duration']??0);
        need($duration>=3&&$duration<=600&&$video->count()===1&&($v['codec_name']??null)==='h264'&&min($v['width']??0,$v['height']??0)>=256&&max($v['width']??0,$v['height']??0)<=4096&&$audio->count()<=1&&(!$audio->count()||$audio->first()['codec_name']==='aac'));
        need((new \finfo(FILEINFO_MIME_TYPE))->file($file)==='video/mp4');
        mark('FFPROBE_RUNTIME_ACTOR');
        mark('MP4_VALIDATION');mark('MP4_BYTES',$size);mark('MP4_DURATION_SECONDS',$duration);
        mark('APP_UPLOAD_MAX_KB',(int)config('social_media.video_max_kb'));
        mark('CLI_UPLOAD_MAX_FILESIZE',ini_get('upload_max_filesize'));
        mark('CLI_POST_MAX_SIZE',ini_get('post_max_size'));
    }
    $stage='connection';
    $pages=\App\Models\SocialMediaPage::connected()->where('provider','linkedin_member')->whereNotNull('expires_at')->get();
    need($pages->count()===1);
    $page=$pages->sole();
    need($page->name==='Samith Ton'&&$page->expires_at?->isFuture()&&preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',$page->provider_page_id));
    need(app(\App\Support\SocialMedia\PublicationBatch::class)->allowed(\App\Models\User::find($page->connected_by)));
    $token=$page->access_token;need(is_string($token)&&$token!=='');
    $settings=app(\App\Support\SocialMedia\PageAuthorization::class)->settings('linkedin');
    $version=$settings['version'];$owner='urn:li:person:'.$page->provider_page_id;
    mark('ELIGIBLE_MEMBER_CONNECTION');
    mark('LINKEDIN_API_VERSION',$version);
    if($mode==='preflight'){$exit=0;}
    else{
        $stage='identity';
        $identity=\Illuminate\Support\Facades\Http::acceptJson()->withToken($token)->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false])->get('https://api.linkedin.com/v2/userinfo');
        mark('MEMBER_IDENTITY_HTTP',$identity->status());
        need($identity->successful()&&is_string($identity->json('sub'))&&hash_equals($page->provider_page_id,$identity->json('sub')));
        mark('MEMBER_IDENTITY');
        if($mode==='poll'){
            $asset=getenv('SMM542_ASSET');need(preg_match('/\Aurn:li:video:[A-Za-z0-9_-]{1,128}\z/',$asset));
            $stage='processing';
            $exit=poll($token,$version,$asset,$owner);
        }else{
            $stage='initialize';
            mark('INITIALIZATION_REQUEST_STARTED','YES');
            $init=api($token,$version)->post('https://api.linkedin.com/rest/videos?action=initializeUpload',['initializeUploadRequest'=>['owner'=>$owner,'fileSizeBytes'=>$size,'uploadCaptions'=>false,'uploadThumbnail'=>false]]);
            mark('VIDEO_INITIALIZE_HTTP',$init->status());
            $asset=$init->json('value.video');$parts=$init->json('value.uploadInstructions');$uploadToken=$init->json('value.uploadToken');
            need($init->successful()&&is_string($asset)&&preg_match('/\Aurn:li:video:[A-Za-z0-9_-]{1,128}\z/',$asset));
            mark('PRIVATE_ASSET',$asset);
            need(is_array($parts)&&is_string($uploadToken)&&strlen($uploadToken)<=8192);
            $stage='partition';
            need(app(\App\Support\SocialMedia\VideoPublisher::class)->validVideoPartition($parts,$size,$asset,true));
            mark('SIGNED_UPLOAD_URL_AND_PARTITION');mark('UPLOAD_PART_COUNT',count($parts));
            $stage='upload';
            $bytes=file_get_contents($file);need(is_string($bytes)&&strlen($bytes)===$size&&hash_equals(getenv('SMM542_SHA'),hash('sha256',$bytes)));
            $etags=[];
            foreach($parts as $index=>$part){
                $chunk=substr($bytes,$part['firstByte'],$part['lastByte']-$part['firstByte']+1);
                $r=\Illuminate\Support\Facades\Http::acceptJson()->connectTimeout(5)->timeout(45)->withOptions(['allow_redirects'=>false])->withBody($chunk,'application/octet-stream')->put($part['uploadUrl']);
                mark('UPLOAD_PART_'.($index+1).'_HTTP',$r->status());
                $etag=trim((string)$r->header('ETag'),'"');
                need($r->successful()&&$r->status()!==202&&$etag!==''&&strlen($etag)<=2048&&!preg_match('/[\x00-\x1F\x7F]/',$etag));
                $etags[]=$etag;
            }
            mark('ALL_PARTS_ACKNOWLEDGED');
            $stage='finalize';
            $r=api($token,$version)->post('https://api.linkedin.com/rest/videos?action=finalizeUpload',['finalizeUploadRequest'=>['video'=>$asset,'uploadToken'=>$uploadToken,'uploadedPartIds'=>$etags]]);
            mark('VIDEO_FINALIZE_HTTP',$r->status());need($r->successful()&&$r->status()!==202);
            mark('FINALIZE_CONFIRMED');
            $stage='processing';
            $exit=poll($token,$version,$asset,$owner);
        }
    }
}catch(\Throwable $e){mark('COMPATIBILITY_BLOCKED_STAGE',$stage);$exit=1;}
finally{
    if($before!==null){
        try{if(appState()===$before){mark('EXISTING_RECORDS_AND_FLAGS_UNCHANGED');}else{mark('EXISTING_RECORDS_AND_FLAGS_UNCHANGED','REVIEW');$exit=1;}}
        catch(\Throwable){mark('RECORD_VERIFICATION','REVIEW');$exit=1;}
    }
    mark('NO_PUBLIC_POST_REQUESTS','YES');mark('NO_DATABASE_WRITES_BY_OPERATOR','YES');mark('NO_TOKEN_OR_SIGNED_URL_PRINTED','YES');
}
exit($exit);
'''
def php(mode,sample="",sha="",asset=""):
    args=["runuser","-u",ACTOR,"--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp","SMM542_MODE="+mode,"SMM542_SAMPLE="+str(sample),"SMM542_SHA="+sha,"SMM542_ASSET="+asset,PHP,"-d","display_errors=0","-d","log_errors=0","-r",PHP_CODE]
    p=subprocess.Popen(args,cwd=SITE,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,text=True)
    filename=REPORT/(mode+"-"+next(tempfile._get_candidate_names())+".log")
    with filename.open("x") as log:
        for line in p.stdout:
            line=line.rstrip("\r\n")
            # All output must be a fixed marker with safe scalar value.
            if re.fullmatch(r"PRIVATE_ASSET=urn:li:video:[A-Za-z0-9_-]{1,128}",line):
                (REPORT/"asset.txt").write_text(line.split("=",1)[1]+"\n")
                log.write("PRIVATE_ASSET_RETAINED=YES\n");log.flush()
                out("PRIVATE_ASSET_RETAINED=YES")
            elif re.fullmatch(r"[A-Z][A-Z0-9_]*=[A-Za-z0-9_.:+-]{1,100}",line):
                log.write(line+"\n");log.flush();out(line)
                if line=="FINALIZE_CONFIRMED=PASS":
                    (REPORT/"finalized").write_text("confirmed\n")
        return p.wait()
def main():
    os.umask(0o077)
    parser=argparse.ArgumentParser()
    parser.add_argument("mode",choices=["test-once","poll-only"])
    parser.add_argument("--authorize",required=True,choices=["ONE_UNPUBLISHED_LINKEDIN_ASSET"])
    args=parser.parse_args()
    need(os.geteuid()==0,"ROOT_REQUIRED")
    need(SITE.resolve()==SITE and (SITE/"artisan").is_file(),"RUNTIME_PATH")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    REPORT.mkdir(mode=0o700,exist_ok=True)
    meta=REPORT.lstat()
    need(stat.S_ISDIR(meta.st_mode) and meta.st_uid==0 and stat.S_IMODE(meta.st_mode)==0o700,"PRIVATE_REPORT_DIR")
    out("REPORT="+str(REPORT))
    for name,pin in PINS.items():need(blob((SITE/name).read_bytes())==pin,"ACCEPTED_SOURCE_DRIFT")
    protected=[SITE/".env",SITE/"routes/console.php",SITE/"routes/social-media.php",SITE/"app/Http/Controllers/Api/BambodiaMcpController.php",*(SITE/p for p in PINS)]
    before={p:digest(p) for p in protected}
    need(not (SITE/"bootstrap/cache/config.php").exists(),"CONFIG_CACHE_PRESENT")
    out("ACCEPTED_VIDEO_SOURCE=PASS")
    code=1
    try:
        if args.mode=="poll-only":
            need((REPORT/"finalized").is_file() and (REPORT/"asset.txt").is_file(),"NO_CONFIRMED_FINALIZED_ASSET")
            asset=(REPORT/"asset.txt").read_text().strip()
            need(re.fullmatch(r"urn:li:video:[A-Za-z0-9_-]{1,128}",asset),"INVALID_PRIVATE_RECEIPT")
            code=php("poll",asset=asset)
        else:
            need(not (REPORT/"attempted").exists(),"ONE_TEST_ALREADY_ATTEMPTED; NO_REINITIALIZATION")
            limits()
            need(pathlib.Path("/usr/bin/ffprobe").is_file(),"FFPROBE_MISSING")
            ffmpeg=shutil.which("ffmpeg")
            need(ffmpeg is not None,"FFMPEG_MISSING")
            # Generate a neutral, genuinely playable MP4 rather than upload private user media.
            with tempfile.TemporaryDirectory(prefix="bambodia-smm542-",dir="/var/tmp") as work:
                root=pathlib.Path(work);sample=root/"compatibility.mp4"
                p=run([ffmpeg,"-hide_banner","-loglevel","error","-f","lavfi","-i","testsrc2=size=640x360:rate=30","-f","lavfi","-i","anullsrc=r=48000:cl=stereo","-t","5","-c:v","libx264","-pix_fmt","yuv420p","-b:v","800k","-c:a","aac","-b:a","96k","-movflags","+faststart","-threads","2","-y",str(sample)],45)
                need(p.returncode==0 and sample.is_file(),"MP4_GENERATION_FAILED")
                p=run([ffmpeg,"-hide_banner","-loglevel","error","-xerror","-i",str(sample),"-f","null","-"],45)
                need(p.returncode==0,"MP4_DECODE_FAILED")
                import pwd
                gid=pwd.getpwnam(ACTOR).pw_gid
                os.chown(root,0,gid);root.chmod(0o750);os.chown(sample,0,gid);sample.chmod(0o640)
                sha=digest(sample)
                out("GENUINE_MP4_DECODE=PASS");out("SAMPLE_SHA256="+sha)
                need(php("preflight",sample,sha)==0,"LOCAL_PREFLIGHT_FAILED")
                # Persist one-shot authorization before contacting the provider.
                with (REPORT/"attempted").open("x") as marker:marker.write("One unpublished asset attempt authorized; do not replay.\n");marker.flush();os.fsync(marker.fileno())
                code=php("test",sample,sha)
        need(all(digest(p)==h for p,h in before.items()),"PROTECTED_SOURCE_CHANGED")
        out("ENV_SCHEDULER_MCP_SOURCE_UNCHANGED=PASS")
        out("SMM542_ASSET_COMPATIBILITY="+("PASS" if code==0 else "PENDING_OR_REJECTED"))
        out("PUBLIC_POSTS_NOT_TESTED; VIDEO_ACTIVATION_NOT_AUTHORIZED_BY_THIS_OPERATOR")
        return code
    finally:out("NO_PUBLICATION_REQUESTS_BY_OPERATOR; NO_ACTIVATION; NO_MIGRATIONS")
if __name__=="__main__":
    try:raise SystemExit(main())
    except RuntimeError as e:out("SMM542_BLOCKED="+str(e));raise SystemExit(1)
    except SystemExit:raise
    except BaseException as e:out("SMM542_BLOCKED="+type(e).__name__);raise SystemExit(1)
