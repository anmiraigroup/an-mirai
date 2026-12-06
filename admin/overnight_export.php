<?php
/** Backward-compatible redirect: PDF export is integrated into the request list. */
require __DIR__.'/_init.php';
go_module('admin','overnight',$_GET);
