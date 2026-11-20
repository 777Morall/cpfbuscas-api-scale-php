<?php
declare(strict_types=1);
require __DIR__.'/../bootstrap.php';
if ($argc!==3) throw new InvalidArgumentException('Uso: php examples/fila.php tarefas.jsonl work/checkpoint.txt');
$checkpoint=$argv[2];
if (!is_dir(dirname($checkpoint)) && !mkdir(dirname($checkpoint),0700,true)) throw new RuntimeException('Não foi possível criar diretório.');
$lock=fopen($checkpoint.'.lock','c');
if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Esta fila já está em execução.');
$identity=hash_file('sha256',$argv[1]);
$done=0;
if (is_file($checkpoint)) {
    $saved=json_decode(file_get_contents($checkpoint),true,512,JSON_THROW_ON_ERROR);
    if (($saved['input'] ?? '')!==$identity) throw new RuntimeException('Arquivo de entrada mudou; use um novo checkpoint.');
    $done=(int)$saved['line'];
}
$input=new SplFileObject($argv[1],'r');
$api=client();
$line=0;
while (!$input->eof()) {
    $raw=trim($input->fgets()); $line++;
    if ($raw==='' || $line<=$done) continue;
    try {
        $task=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($task) || !is_string($task['module'] ?? null) || !is_array($task['params'] ?? null)) throw new InvalidArgumentException('Tarefa inválida.');
        if (($task['module'] ?? '')==='veiculos_placamassa') throw new InvalidArgumentException('Fila aceita somente GET; POST requer conferência manual.');
        $result=$api->query($task['module'],$task['params']);
        echo json_encode(['line'=>$line,'result'=>$result],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
        $state=json_encode(['input'=>$identity,'line'=>$line],JSON_THROW_ON_ERROR);
        if (file_put_contents($checkpoint.'.tmp',$state)===false || !rename($checkpoint.'.tmp',$checkpoint)) throw new RuntimeException('Falha ao salvar checkpoint.');
    } catch (Throwable $e) {
        fwrite(STDERR,'Falha na linha '.$line.'. Revise antes de retomar.'.PHP_EOL);
        throw $e;
    }
}
