<?php
declare(strict_types=1);
function backup_directory(): string { return data_directory().'/backup'; }
function site_write_lock() {
    $dir=backup_directory();if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Nu se poate crea folderul privat backup.');
    $lock=fopen($dir.'/backup.lock','c');if(!$lock||!flock($lock,LOCK_SH))throw new RuntimeException('Nu se poate obține accesul pentru scriere.');return $lock;
}
function backup_status(): array {
    $dir=backup_directory();$state=is_file($dir.'/state.json')?json_decode(file_get_contents($dir.'/state.json'),true):[];
    $files=[];foreach(glob($dir.'/bebegymapp-*.zip')?:[] as $file)$files[]=['name'=>basename($file),'bytes'=>filesize($file),'created'=>date(DATE_ATOM,filemtime($file))];
    usort($files,fn($a,$b)=>strcmp($b['name'],$a['name']));
    return ['files'=>$files,'last_success'=>$state['last_success']??null,'last_attempt'=>$state['last_attempt']??null,'error'=>$state['error']??null,'interval_hours'=>48,'directory'=>$dir,'zip_available'=>class_exists('ZipArchive')];
}
function create_backup(bool $force=false): array {
    db();$dir=backup_directory();if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Nu se poate crea folderul privat backup.');
    $lock=fopen($dir.'/backup.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Un backup rulează deja.');
    $temp=null;$snapshot=null;
    try {
        $status=backup_status();$last=$status['last_success'];
        if(!$force&&$last&&time()-strtotime($last)<172800)return ['skipped'=>true,'last_success'=>$last];
        $state=['last_success'=>$last,'last_attempt'=>date(DATE_ATOM),'error'=>null];
        if(!class_exists('ZipArchive'))throw new RuntimeException('Activează extensia PHP zip pentru backup.');
        $name='bebegymapp-'.date('Y-m-d_H-i-s').'-'.bin2hex(random_bytes(3)).'.zip';$temp=$dir.'/'.$name.'.part';
        $snapshot=$dir.'/snapshot-'.bin2hex(random_bytes(8)).'.sqlite';
        db()->exec('VACUUM INTO '.db()->quote($snapshot));chmod($snapshot,0600);
        $zip=new ZipArchive();if($zip->open($temp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Arhiva nu poate fi creată.');
        $base=realpath(ROOT);$count=0;
        try {
            $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS));
            foreach($iterator as $file){
                if($file->isLink()||!$file->isFile())continue;
                $relative=str_replace('\\','/',substr($file->getPathname(),strlen($base)+1));
                if(preg_match('~(^|/)(backup|\.git)(/|$)|(^|/)(error_log|setup-key\.php|COD-INSTALARE-PRIVAT\.txt)$|\.(zip|sqlite|sqlite-wal|sqlite-shm|part|log)$~i',$relative))continue;
                if(!$zip->addFile($file->getPathname(),'site/'.$relative))throw new RuntimeException('Nu se poate arhiva '.$relative);
                $count++;
            }
            if(!$zip->addFile($snapshot,'private/cms.sqlite'))throw new RuntimeException('Baza de date nu poate fi arhivată.');
            $zip->addFromString('BACKUP-INFO.json',json_encode(['created'=>date(DATE_ATOM),'site_url'=>site_settings()['site_url'],'site_files'=>$count,'database'=>'private/cms.sqlite','restore'=>'Restore site/ to document root and private/cms.sqlite to BEBEGYMAPP_DATA_DIR outside the public directory.'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
            if(!$zip->close())throw new RuntimeException('Arhiva nu a putut fi finalizată.');
        } catch(Throwable $e){@$zip->close();throw $e;}
        if(!rename($temp,$dir.'/'.$name))throw new RuntimeException('Arhiva nu poate fi finalizată.');$temp=null;chmod($dir.'/'.$name,0600);
        $state['last_success']=date(DATE_ATOM);atomic_write($dir.'/state.json',json_encode($state));chmod($dir.'/state.json',0600);
        return ['name'=>$name,'bytes'=>filesize($dir.'/'.$name),'created'=>$state['last_success']];
    } catch(Throwable $e){
        $state=['last_success'=>$last??null,'last_attempt'=>date(DATE_ATOM),'error'=>$e->getMessage()];atomic_write($dir.'/state.json',json_encode($state));throw $e;
    } finally {if($temp&&is_file($temp))unlink($temp);if($snapshot&&is_file($snapshot))unlink($snapshot);flock($lock,LOCK_UN);fclose($lock);}
}
