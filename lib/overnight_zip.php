<?php
declare(strict_types=1);
/** Minimal UTF-8 ZIP writer. PharData encodes Japanese names as #UXXXX; this preserves them. */
final class OvUtf8Zip {
    private string $locals='';private string $central='';private int $count=0;
    public function add(string $path,string $body):void {
        if($this->count>=200)throw new RuntimeException('ZIP entry count exceeded');
        if($path===''||str_contains($path,'..')||str_starts_with($path,'/')||str_contains($path,'\\'))throw new RuntimeException('Invalid ZIP path');
        $path=str_replace("\0",'',$path);$len=strlen($path);$size=strlen($body);
        if($len>65535||$size>30*1024*1024)throw new RuntimeException('ZIP entry too large');
        $now=getdate();$tm=(($now['hours']&31)<<11)|(($now['minutes']&63)<<5)|((int)($now['seconds']/2)&31);
        $dt=((max(1980,$now['year'])-1980)<<9)|(($now['mon']&15)<<5)|($now['mday']&31);
        $crc=(int)sprintf('%u',crc32($body));$flag=0x0800;$offset=strlen($this->locals);
        $this->locals.=pack('VvvvvvVVVvv',0x04034b50,20,$flag,0,$tm,$dt,$crc,$size,$size,$len,0).$path.$body;
        $this->central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,$flag,0,$tm,$dt,$crc,$size,$size,$len,0,0,0,0,0,$offset).$path;
        $this->count++;
    }
    public function finish():string {
        if($this->count===0)throw new RuntimeException('Empty ZIP');
        return $this->locals.$this->central.pack('VvvvvVVv',0x06054b50,0,0,$this->count,$this->count,strlen($this->central),strlen($this->locals),0);
    }
}
