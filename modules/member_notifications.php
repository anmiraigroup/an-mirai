<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();require_once __DIR__.'/../lib/v094_compat.php';go_module('public','member');
