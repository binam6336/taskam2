<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\AI\Services;
use KarlixLaravel\Shared\Database\DB;

/** پیشنهاد مدل مجوز اجرا نیست؛ تصمیم کاربر به درخواست، طرح و نسخهٔ تسک گره می‌خورد. */
final class NoteConfirmation
{
    public const TTL = 900;
    public const DECISIONS_PER_MINUTE = 30;
    private const SENSITIVE = ['assign_user','set_confidential','block_task'];
    public static function needed(array $actions): bool { return (bool) array_intersect(array_column($actions,'type'), self::SENSITIVE); }
    private static function classes(string $actions): array {
        $native = str_starts_with($actions, 'KarlixLaravel\\');
        return [$native?'KarlixLaravel\\Shared\\Persistence\\Repositories\\TaskModel':'KarlixLaravel\\Shared\\Persistence\\Repositories\\TaskModel', $native?'KarlixLaravel\\Shared\\Domain\\Access':'KarlixLaravel\\Shared\\Domain\\Access'];
    }
    private static function fingerprint(array $task, int $note): string {
        $keys=['title','description','project_id','assignee_id','subject_id','board_status','is_completed','is_confidential','blocked_at','due_date','due_time','priority','priority_percent','workflow_state'];
        return hash('sha256',json_encode([array_intersect_key($task,array_flip($keys)),DB::value('SELECT note FROM task_notes WHERE id=?',[$note])],JSON_THROW_ON_ERROR));
    }
    /** کلید تأیید مستقل است؛ نبود APP_KEY نباید پیشنهاد را بی‌صدا پنهان کند. */
    private static function signingKey(): ?string {
        $key=(string)env('APP_KEY','');
        if($key!=='')return $key;
        $dir=BASE_PATH.'/storage/app';
        if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))return null;
        $file=$dir.'/ai-confirmation.key';
        $mask=umask(0077);
        try{$handle=@fopen($file,'c+b');}finally{umask($mask);}
        if(!$handle)return null;
        try{
            if(!flock($handle,LOCK_EX))return null;
            $key=trim((string)stream_get_contents($handle,256));
            if($key===''){
                $key=bin2hex(random_bytes(32));rewind($handle);
                if(fwrite($handle,$key)!==strlen($key)||!fflush($handle))return null;
                @chmod($file,0600);
            }
            return preg_match('/^[a-f0-9]{64}$/D',$key)?$key:null;
        }finally{flock($handle,LOCK_UN);fclose($handle);}
    }
    private static function token(array $req, array $proposal): string {
        return hash_hmac('sha256',json_encode([(int)$req['id'],(int)$req['user_id'],(int)$req['task_id'],(int)$req['note_id'],$proposal],JSON_THROW_ON_ERROR),self::signingKey() ?? throw new \RuntimeException('AI confirmation signing key unavailable'));
    }
    public static function propose(array $req, array $task, array $actions, array $bad): void {
        if(self::signingKey()===null)throw new \RuntimeException('AI confirmation signing key unavailable');
        $p=['actions'=>$actions,'bad'=>$bad,'expires'=>time()+self::TTL,'nonce'=>bin2hex(random_bytes(16)),'fingerprint'=>self::fingerprint($task,(int)$req['note_id'])];
        DB::run("UPDATE ai_requests SET status='confirmation', actions=?, retry_at=NULL WHERE id=? AND status='running'",[json_encode($p,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),(int)$req['id']]);
    }
    public static function preview(string $actionsClass,int $actor,int $task,int $note): ?array {
        $req=DB::one("SELECT * FROM ai_requests WHERE user_id=? AND task_id=? AND note_id=? AND status='confirmation'",[$actor,$task,$note]);
        [$model,$access]=self::classes($actionsClass);$t=$model::raw($task);
        if (!$req || !$t || !DB::value("SELECT 1 FROM users WHERE id=? AND status='active' AND is_bot=0",[$actor]) || $t['blocked_at'] || !$access::canTask($t,$actor,'view') || !$access::canTask($t,$actor,'notes') || self::signingKey()===null) return null;
        $p=json_decode((string)$req['actions'],true);if(!is_array($p)||!isset($p['actions'],$p['fingerprint'],$p['expires']))return null;
        $board=(str_starts_with($actionsClass,'KarlixLaravel\\')?'KarlixLaravel\\Shared\\Domain\\Workflows\\Services\\BoardConfig':'KarlixLaravel\\Shared\\Domain\\Workflows\\Services\\BoardConfig');
        $items=[];
        foreach($p['actions'] as $a){
            $detail=match($a['type']){
                'assign_user'=>(string)$a['name'],
                'change_status'=>(string)($board::info((int)$t['project_id'],$a['status'])['label']??$a['status']),
                'set_confidential'=>$a['enabled']?'محرمانه':'عادی',
                'block_task'=>'مسدود کردن همین تسک',
                default=>(string)($a['value']??$a['title']??$a['date']??''),
            };
            $items[]=['label'=>$actionsClass::TYPES[$a['type']], 'detail'=>mb_substr($detail,0,500)];
        }
        return ['token'=>self::token($req,$p),'items'=>$items,'expired'=>$p['expires']<time(),'stale'=>!hash_equals($p['fingerprint'],self::fingerprint($t,$note))];
    }
    public static function decide(string $actionsClass,int $actor,int $task,int $note,string $decision,string $token): array {
        return DB::transaction(static function()use($actionsClass,$actor,$task,$note,$decision,$token){
            $fail=static fn()=>['ok'=>false,'message'=>'پیش‌نمایش معتبر نیست یا دسترسی شما تغییر کرده است؛ دوباره درخواست دهید.','http'=>409];
            $req=DB::one('SELECT * FROM ai_requests WHERE task_id=? AND note_id=? AND user_id=? FOR UPDATE',[$task,$note,$actor]);
            if(!$req || $req['status']!=='confirmation' || !in_array($decision,['confirm','cancel'],true))return $fail();
            $preview=self::preview($actionsClass,$actor,$task,$note);
            if(!$preview || !hash_equals($preview['token'],$token))return $fail();
            if($decision==='cancel') {DB::run("UPDATE ai_requests SET status='cancelled', finished_at=NOW() WHERE id=?",[$req['id']]);return ['ok'=>true,'state'=>'cancelled'];}
            if($preview['expired'] || $preview['stale'])return $fail();
            // همان تسک در تمام مراحل قفل است و خدمات اصلی مجوز هر عمل را دوباره بررسی می‌کنند.
            $project=DB::value('SELECT project_id FROM tasks WHERE id=?',[$task]);
            if ($project) DB::one('SELECT id FROM projects WHERE id=? FOR UPDATE',[$project]);
            DB::one('SELECT id FROM tasks WHERE id=? FOR UPDATE',[$task]);
            [, $access] = self::classes($actionsClass);$access::forgetProjectRoles();
            $preview=self::preview($actionsClass,$actor,$task,$note);
            if(!$preview || $preview['expired'] || $preview['stale'])return $fail();
            $p=json_decode($req['actions'],true);$results=[];
            DB::run("UPDATE ai_requests SET status='running' WHERE id=?",[$req['id']]);
            foreach($p['actions'] as $a)$results[]=['type'=>$a['type'],'label'=>$actionsClass::TYPES[$a['type']]]+$actionsClass::run($a,$actor,$task);
            [$model] = self::classes($actionsClass);$fresh=$model::raw($task)??[];
            foreach($results as &$result) if($result['ok'] && $result['expect']!==null && !$actionsClass::verify($result['expect'],$fresh)){$result['ok']=false;$result['text']='تغییر در بررسی نهایی تأیید نشد.';}
            unset($result);
            foreach($p['bad'] as $bad)$results[]=['ok'=>false,'type'=>$bad['type'],'label'=>$bad['label'],'text'=>$bad['message']];
            $ok=count(array_filter($results,static fn($r)=>$r['ok']));$state=$ok===count($results)?'done':($ok?'partial':'failed');
            $text="نتیجهٔ تغییرات تأییدشده:\n".implode("\n",array_map(static fn($r)=>($r['ok']?'✓ ':'✗ ').$r['label'].': '.$r['text'],$results));
            $bot=\KarlixLaravel\Shared\Persistence\Repositories\UserModel::botId();$nid=DB::insert('task_notes',['task_id'=>$task,'user_id'=>$bot,'note'=>$text]);
            DB::run('UPDATE ai_requests SET status=?, actions=?, reply_note_id=?, finished_at=NOW() WHERE id=?',[$state,json_encode($results,JSON_UNESCAPED_UNICODE),$nid,$req['id']]);
            \KarlixLaravel\Shared\Core\Audit::log($actor,'ai.note.confirm',['task'=>$task,'note'=>$note,'request'=>$req['id'],'state'=>$state]);
            return ['ok'=>true,'state'=>$state];
        });
    }
}
