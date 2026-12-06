<?php
/** Redirect legacy URLs to the renamed administration module. */
require_once __DIR__.'/../core.php';
header('Location: '.module_url('admin','chinachess',$_GET),true,307);
exit;
