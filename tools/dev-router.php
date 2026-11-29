<?php
/* Server lokal yang meniru vercel.json (statis dari public/, selainnya ke front controller).
   DB_HOST=127.0.0.1 DB_USER=root DB_NAME=ecotrack php -S 127.0.0.1:8080 -t public tools/dev-router.php */
$u=parse_url($_SERVER['REQUEST_URI']);$path=$u['path'];
if($path!=='/'&&is_file(__DIR__.'/../public'.$path))return false;
$_GET['__p']=$path;$_SERVER['SCRIPT_NAME']='/api/index.php';chdir(__DIR__.'/../api');
require __DIR__.'/../api/index.php';
