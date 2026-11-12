<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['data-dir:','force']);if(!empty($options['data-dir']))putenv('BEBEGYMAPP_DATA_DIR='.$options['data-dir']);
require __DIR__.'/core.php';require __DIR__.'/backup.php';
try{echo json_encode(create_backup(array_key_exists('force',$options)),JSON_UNESCAPED_SLASHES).PHP_EOL;}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
