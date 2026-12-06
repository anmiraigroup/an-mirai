<?php
/** Optional local UCI engine for the Xiangqi game. */
function esco_xiangqi_engine(): ?array {
    global $config;
    if(PHP_OS_FAMILY==='Windows'||!function_exists('proc_open'))return null;
    foreach(['pikafish','fairy_stockfish'] as $type){
        $configured=$config[$type.'_binary']??getenv('ESCO_'.strtoupper($type).'_BINARY');
        if(!is_string($configured)||$configured==='')continue;
        $path=realpath($configured);
        if($path===false||!is_file($path)||!is_executable($path))continue;
        if($type==='pikafish'&&!is_readable(dirname($path).'/pikafish.nnue'))continue;
        return ['type'=>$type,'path'=>$path,'label'=>$type==='pikafish'?'Pikafish':'Fairy-Stockfish'];
    }
    return null;
}

function esco_pikafish_fen(mixed $board,mixed $turn): ?string {
    if(!in_array($turn,['r','b'],true)||!is_array($board)||!array_is_list($board)||count($board)!==10)return null;
    $ranks=[];$counts=[];
    foreach($board as $y=>$rank){
        if(!is_array($rank)||!array_is_list($rank)||count($rank)!==9)return null;
        $line='';$empty=0;
        foreach($rank as $x=>$piece){
            if(!is_string($piece)||strlen($piece)!==1||!str_contains('.rnbakcpRNBAKCP',$piece))return null;
            if($piece==='.'){++$empty;continue;}
            $limit=match(strtolower($piece)){'k'=>1,'p'=>5,default=>2};
            $counts[$piece]=($counts[$piece]??0)+1;
            if($counts[$piece]>$limit)return null;
            if(($piece==='K'||$piece==='k')&&($x<3||$x>5||($piece==='K'?$y<7:$y>2)))return null;
            if($empty){$line.=$empty;$empty=0;}
            $line.=$piece;
        }
        $ranks[]=$line.($empty?:'');
    }
    if(($counts['K']??0)!==1||($counts['k']??0)!==1)return null;
    return implode('/',$ranks).' '.($turn==='r'?'w':'b').' - - 0 1';
}

function esco_xiangqi_uci_move(array $engine,string $fen): ?string {
    $binary=$engine['path'];
    $type=$engine['type'];
    $fairy=$type==='fairy_stockfish';
    global $config;
    $time=max(300,min(4000,(int)($config[$type.'_movetime_ms']??1800)));
    $threads=max(1,min(4,(int)($config[$type.'_threads']??2)));
    $lock=@fopen(sys_get_temp_dir().'/esco-xiangqi-engine-'.hash('sha256',__DIR__).'.lock','c');
    if($lock===false)return null;
    $process=null;$pipes=[];
    try{
        if(!flock($lock,LOCK_EX|LOCK_NB))return null;
        $process=@proc_open([$binary],[
            0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','a']
        ],$pipes,dirname($binary));
        if(!is_resource($process))return null;
        stream_set_blocking($pipes[1],false);
        $deadline=microtime(true)+7;
        $send=static function(string $line)use($pipes): bool {
            return @fwrite($pipes[0],$line."\n")===strlen($line)+1;
        };
        if(!$send('uci'))return null;
        $buffer='';$stage=0;$identified=false;$hasXiangqi=false;
        while(microtime(true)<$deadline){
            $chunk=fread($pipes[1],4096);
            if($chunk===false)return null;
            if($chunk===''){
                if(feof($pipes[1]))return null;
                usleep(10000);continue;
            }
            $buffer.=$chunk;
            if(strlen($buffer)>32000)return null;
            while(($newline=strpos($buffer,"\n"))!==false){
                $line=trim(substr($buffer,0,$newline));$buffer=substr($buffer,$newline+1);
                if($stage===0&&str_starts_with($line,'id name ')&&stripos($line,$engine['label'])!==false)$identified=true;
                if($stage===0&&preg_match('/^option name UCI_Variant .*\b(?:var|default) xiangqi(?:\s|$)/i',$line))$hasXiangqi=true;
                if($stage===0&&$line==='uciok'){
                    if(!$identified||!$send('setoption name Threads value '.$threads)||!$send('setoption name Hash value 64'))return null;
                    if($fairy&&(!$hasXiangqi||!$send('setoption name UCI_Variant value xiangqi')))return null;
                    if(!$send('isready'))return null;
                    $stage=1;
                }elseif($stage===1&&$line==='readyok'){
                    if(!$send('position fen '.$fen)||!$send('go movetime '.$time))return null;
                    $stage=2;
                }elseif($stage===2&&str_starts_with($line,'bestmove ')){
                    $pattern=$fairy?'/^bestmove ([a-i])(10|[1-9])([a-i])(10|[1-9])(?:\s|$)/D':
                        '/^bestmove ([a-i][0-9][a-i][0-9])(?:\s|$)/D';
                    if(!preg_match($pattern,$line,$match))return null;
                    $send('quit');
                    return $fairy?$match[1].((int)$match[2]-1).$match[3].((int)$match[4]-1):$match[1];
                }elseif(str_starts_with($line,'bestmove ')||str_starts_with($line,'CRITICAL ERROR')){
                    return null;
                }
            }
        }
        return null;
    }finally{
        foreach($pipes as $pipe)fclose($pipe);
        if(is_resource($process)){
            if(proc_get_status($process)['running'])proc_terminate($process,9);
            proc_close($process);
        }
        fclose($lock);
    }
}
