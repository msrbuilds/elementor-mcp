<?php
use PHPUnit\Framework\TestCase;
final class CloudConfigDeploymentTest extends TestCase {
 public static function fixtures():array { return array('validation'=>array('cloud-config-deployment.php'),'disabled tools list'=>array('config-deployment-lists.php')); }
 /** @dataProvider fixtures */
 public function test_contract(string $fixture):void {
  $process=proc_open(array(PHP_BINARY,__DIR__.'/fixtures/'.$fixture),array(0=>array('pipe','r'),1=>array('pipe','w'),2=>array('pipe','w')),$pipes);
  fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
  $this->assertSame(0,proc_close($process),$output.$error);$this->assertSame("PASS\n",$output,$error);
 }
}
