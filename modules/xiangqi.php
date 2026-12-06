<?php
/** Redirect legacy URLs to the renamed public module. */
require_once __DIR__.'/../core.php';
header('Location: '.module_url('public','chinachess',$_GET),true,307);
exit;
