<?php
declare(strict_types=1);

/** Create missing Apache deny/execute rules for private and upload directories. */
function hrm_security_harden_directories():void {
    static $done=false;
    if($done)return;
    $done=true;
    $root=realpath(dirname(__DIR__));
    if($root===false)return;
    $rules=[
        'uploads'=>"Options -Indexes\n<FilesMatch \"(?i)\\.(?:php[0-9]?|phtml|phar|cgi|pl|py|sh|shtml|fcgi)$\">\n Require all denied\n</FilesMatch>\n",
        'lib'=>"Options -Indexes\nRequire all denied\n",
        'menu/meta'=>"Options -Indexes\nRequire all denied\n",
        'storage'=>"Options -Indexes\nRequire all denied\n",
    ];
    foreach($rules as $relative=>$body){
        $candidate=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relative);
        if(is_link($candidate)||!is_dir($candidate))continue;
        $directory=realpath($candidate);
        if($directory===false||!str_starts_with($directory,$root.DIRECTORY_SEPARATOR))continue;
        $path=$directory.DIRECTORY_SEPARATOR.'.htaccess';
        if(is_file($path)||is_link($path))continue;
        $handle=@fopen($path,'x');
        if($handle===false)continue;
        try{fwrite($handle,$body);fflush($handle);}finally{fclose($handle);}
        @chmod($path,0644);
    }
}
