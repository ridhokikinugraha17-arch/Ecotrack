<?php
/* Endpoint JSON & ekspor. Endpoint publik TIDAK pernah memuat data pribadi pelapor (nama/telepon). */

function h_api_health(){
 try{db();$ok=true;$v=schema_version();}catch(Throwable $x){json_out(['ok'=>false,'db'=>false],503);}
 json_out(['ok'=>true,'db'=>true,'schema'=>$v,'schema_required'=>SCHEMA_REQUIRED,'schema_current'=>$v>=SCHEMA_REQUIRED,'time'=>date('c')]);}

function h_api_notif(){
 $u=need_api();
 if(is_post()){chk();$b=json_decode(file_get_contents('php://input'),true)?:[];if(($b['act']??'')==='read')q('UPDATE notifications SET is_read=1 WHERE user_id=?',[$u['id']]);json_out(['ok'=>true]);}
 $items=q('SELECT message,link,is_read,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 15',[$u['id']])->fetchAll();
 $un=count($items)<15?count(array_filter($items,fn($r)=>!(int)$r['is_read'])):(int)q('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0',[$u['id']])->fetchColumn();
 json_out(['ok'=>true,'unread'=>$un,'items'=>array_map(fn($r)=>['message'=>$r['message'],'link'=>$r['link'],'is_read'=>(int)$r['is_read'],'ago'=>ago($r['created_at'])],$items)]);}

function pub_reports(array $f=[],int $lim=500,int $pg=1):array{
 $w=["l.lat IS NOT NULL","r.status<>'Ditolak'"];$p=[];
 if(!empty($f['status'])&&in_array($f['status'],STATUS,true)&&$f['status']!=='Ditolak'){$w[]='r.status=?';$p[]=$f['status'];}
 if(!empty($f['kab'])){$w[]='l.kabupaten=?';$p[]=$f['kab'];}
 $lim=max(1,min(500,$lim));$off=max(0,($pg-1)*$lim);
 return array_map(fn($r)=>['ticket'=>$r['ticket'],'title'=>$r['title'],'cat'=>$r['cat'],'kabupaten'=>$r['kabupaten'],'kecamatan'=>$r['kecamatan'],'status'=>$r['status'],'urgency'=>$r['urgency'],'created_at'=>$r['created_at'],'lat'=>(float)$r['lat'],'lng'=>(float)$r['lng'],'is_demo'=>(int)$r['is_demo']],
  q("SELECT r.ticket,r.title,r.status,r.urgency,r.created_at,r.is_demo,c.name cat,l.kabupaten,l.kecamatan,l.lat,l.lng FROM reports r LEFT JOIN report_categories c ON c.id=r.category_id JOIN locations l ON l.id=r.location_id WHERE ".implode(' AND ',$w)." ORDER BY r.id DESC LIMIT $lim OFFSET $off",$p)->fetchAll());}
function h_api_map_reports(){
 $lim=isset($_GET['limit'])&&ctype_digit((string)$_GET['limit'])?(int)$_GET['limit']:500;
 $pg=isset($_GET['page'])&&ctype_digit((string)$_GET['page'])?(int)$_GET['page']:1;
 $f=['status'=>inp('status',20,'get'),'kab'=>inp('kab',60,'get')];
 json_out(['ok'=>true,'data'=>pub_reports($f,$lim,$pg)],200,'public, max-age=0, s-maxage=60, stale-while-revalidate=300');}

function bank_format_row(array $r,array $types):array{
 $v=!(int)$r['is_demo'];
 return ['id'=>(int)$r['id'],'name'=>$r['name'],'address'=>$v?$r['address']:null,'manager'=>$v?$r['manager']:null,'phone'=>$v?$r['phone']:null,'kabupaten'=>$r['kabupaten'],'kecamatan'=>$r['kecamatan'],'lat'=>$r['lat']!==null?(float)$r['lat']:null,'lng'=>$r['lng']!==null?(float)$r['lng']:null,'hours'=>$v?$r['hours']:null,'verified'=>$v,'services'=>array_values(array_filter(array_map('trim',explode(',',(string)$r['services'])))),'description'=>$r['description'],'photo'=>$r['photo']?img_url($r['photo']):null,'status'=>$r['status']?:'Buka','is_demo'=>(int)$r['is_demo'],'accepts'=>$v?($types[$r['id']]??[]):[]];}

function bank_by_id(int $id):?array{
 $r=q("SELECT id,name,address,manager,phone,kabupaten,kecamatan,lat,lng,hours,services,description,photo,status,is_demo FROM waste_banks WHERE id=? AND COALESCE(status,'Buka')<>'Nonaktif' LIMIT 1",[$id])->fetch();
 if(!$r)return null;
 $types=[];if(!(int)$r['is_demo']){foreach(q('SELECT waste_type,price FROM waste_bank_categories WHERE waste_bank_id=? ORDER BY waste_type',[$id])->fetchAll() as $t)$types[$id][]=['jenis'=>$t['waste_type'],'harga'=>(int)$t['price']];}
 return bank_format_row($r,$types);}

function bank_rows(array $f=[],int $lim=500,int $pg=1):array{
 $w=["COALESCE(b.status,'Buka')<>'Nonaktif'"];$p=[];
 if(!empty($f['kab'])){$w[]='b.kabupaten=?';$p[]=$f['kab'];}if(!empty($f['kec'])){$w[]='b.kecamatan=?';$p[]=$f['kec'];}
 if(!empty($f['q'])){$w[]='(b.name LIKE ? OR b.address LIKE ? OR b.kabupaten LIKE ? OR b.kecamatan LIKE ?)';$l='%'.str_replace(['%','_'],['\%','\_'],$f['q']).'%';array_push($p,$l,$l,$l,$l);}
 if(!empty($f['layanan'])){$w[]='b.services LIKE ?';$p[]='%'.$f['layanan'].'%';}
 if(!empty($f['jenis'])){$w[]='EXISTS(SELECT 1 FROM waste_bank_categories c WHERE c.waste_bank_id=b.id AND c.waste_type LIKE ?)';$p[]='%'.$f['jenis'].'%';}
 $lim=max(1,min(500,$lim));$off=max(0,($pg-1)*$lim);
 $rows=q('SELECT b.id,b.name,b.address,b.manager,b.phone,b.kabupaten,b.kecamatan,b.lat,b.lng,b.hours,b.services,b.description,b.photo,b.status,b.is_demo FROM waste_banks b WHERE '.implode(' AND ',$w)." ORDER BY b.kabupaten,b.name LIMIT $lim OFFSET $off",$p)->fetchAll();
 $types=[];$verIds=array_values(array_map('intval',array_column(array_filter($rows,fn($r)=>!(int)$r['is_demo']),'id')));
 if($verIds){$ids=implode(',',$verIds);foreach(q("SELECT waste_bank_id,waste_type,price FROM waste_bank_categories WHERE waste_bank_id IN ($ids) ORDER BY waste_type")->fetchAll() as $t)$types[$t['waste_bank_id']][]=['jenis'=>$t['waste_type'],'harga'=>(int)$t['price']];}
 /* Data berlabel demo/belum diverifikasi: kontak, alamat, pengelola, dan jam operasional TIDAK dikirim ke publik (bukan layanan nyata) */
 return array_map(fn($r)=>bank_format_row($r,$types),$rows);}
function h_api_banks(){$f=['kab'=>inp('kab',60,'get'),'kec'=>inp('kec',60,'get'),'q'=>inp('q',60,'get'),'layanan'=>inp('layanan',30,'get'),'jenis'=>inp('jenis',40,'get')];
 $lim=isset($_GET['limit'])&&ctype_digit((string)$_GET['limit'])?(int)$_GET['limit']:500;
 $pg=isset($_GET['page'])&&ctype_digit((string)$_GET['page'])?(int)$_GET['page']:1;
 json_out(['ok'=>true,'data'=>bank_rows($f,$lim,$pg)],200,'public, max-age=0, s-maxage=120, stale-while-revalidate=600');}

function fac_rows():array{try{return array_map(fn($r)=>$r+[],q('SELECT id,kind,name,kabupaten,kecamatan,address,lat,lng,capacity_ton_day,operator,status,notes,source FROM facilities WHERE lat IS NOT NULL AND lng IS NOT NULL ORDER BY kind,name')->fetchAll());}catch(Throwable $x){return [];}}
function h_api_facilities(){json_out(['ok'=>true,'data'=>fac_rows()],200,'public, max-age=0, s-maxage=120, stale-while-revalidate=600');}
function h_api_composition(){$t=(int)($_GET['tahun']??0);try{$r=$t?q('SELECT tahun,wilayah,material,persen,source FROM waste_composition WHERE tahun=? ORDER BY tahun DESC,wilayah,persen DESC',[$t])->fetchAll():q('SELECT tahun,wilayah,material,persen,source FROM waste_composition ORDER BY tahun DESC,wilayah,persen DESC')->fetchAll();}catch(Throwable $x){$r=[];}
 json_out(['ok'=>true,'data'=>array_map(fn($x)=>['tahun'=>(int)$x['tahun'],'wilayah'=>$x['wilayah'],'material'=>$x['material'],'persen'=>(float)$x['persen'],'source'=>$x['source']],$r)],200,'public, max-age=0, s-maxage=120, stale-while-revalidate=600');}

/* ---- khusus admin: data laporan lengkap (memuat kontak pelapor) ---- */
function report_export_rows():array{
 $w=['1=1'];$p=[];$st=inp('status',20,'get');if(in_array($st,STATUS,true)){$w[]='r.status=?';$p[]=$st;}
 $k=inp('kab',60,'get');if($k!==''){$w[]='l.kabupaten=?';$p[]=$k;}
 $a=inp('dari',10,'get');if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$a)){$w[]='r.created_at>=?';$p[]=$a;}$b=inp('sampai',10,'get');if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$b)){$w[]='r.created_at<?';$p[]=date('Y-m-d',strtotime($b.' +1 day'));}
 return q('SELECT r.ticket,r.title,c.name kategori,r.urgency urgensi,r.status,l.kabupaten,l.kecamatan,l.address alamat,l.lat,l.lng,r.reporter_name pelapor,r.phone kontak,u.name petugas,r.created_at dibuat,r.verified_at diverifikasi,r.resolved_at selesai,r.is_demo demo FROM reports r LEFT JOIN report_categories c ON c.id=r.category_id LEFT JOIN locations l ON l.id=r.location_id LEFT JOIN report_assignments ra ON ra.report_id=r.id LEFT JOIN officers o ON o.id=ra.officer_id LEFT JOIN users u ON u.id=o.user_id WHERE '.implode(' AND ',$w).' ORDER BY r.id DESC LIMIT 5000',$p)->fetchAll();}
function h_api_admin_reports(){$u=need_api(['admin']);$d=report_export_rows();audit('export.reports','report','',count($d).' baris (json)');json_out(['ok'=>true,'data'=>$d,'generated'=>date('c')]);}
function h_export_reports_csv(){$u=need(['admin']);$d=report_export_rows();audit('export.reports','report','',count($d).' baris (csv)');
 while(ob_get_level())ob_end_clean();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="laporan_ecotrack_'.date('Ymd').'.csv"');header('Cache-Control: no-store');echo "\xEF\xBB\xBF";$o=fopen('php://output','w');
 fputcsv($o,['Tiket','Judul','Kategori','Urgensi','Status','Kabupaten/Kota','Kecamatan','Alamat','Lat','Lng','Pelapor','Kontak','Petugas','Dibuat','Diverifikasi','Selesai','Data demo']);
 foreach($d as $r)fputcsv($o,array_map(fn($v)=>is_string($v)&&preg_match('/^[=+\-@\t\r]/',$v)?"'".$v:$v,array_values($r))); /* cegah formula injection di Excel */
 exit;}

/* ---- ekspor spasial (GeoJSON) - publik, tanpa data pribadi ---- */
function h_export_geojson(){$layer=inp('layer',20,'get')?:'bank';$f=[];
 if($layer==='bank'){foreach(bank_rows() as $b)if($b['lat']!==null)$f[]=['type'=>'Feature','geometry'=>['type'=>'Point','coordinates'=>[$b['lng'],$b['lat']]],'properties'=>['id'=>$b['id'],'nama'=>$b['name'],'kabupaten'=>$b['kabupaten'],'kecamatan'=>$b['kecamatan'],'alamat'=>$b['address'],'status'=>$b['status'],'layanan'=>implode(', ',$b['services'])]];}
 elseif($layer==='fasilitas'){foreach(fac_rows() as $b)$f[]=['type'=>'Feature','geometry'=>['type'=>'Point','coordinates'=>[(float)$b['lng'],(float)$b['lat']]],'properties'=>['jenis'=>$b['kind'],'nama'=>$b['name'],'kabupaten'=>$b['kabupaten'],'kapasitas_ton_hari'=>$b['capacity_ton_day'],'status'=>$b['status']]];}
 elseif($layer==='laporan'){foreach(pub_reports() as $b)$f[]=['type'=>'Feature','geometry'=>['type'=>'Point','coordinates'=>[$b['lng'],$b['lat']]],'properties'=>['tiket'=>$b['ticket'],'judul'=>$b['title'],'kategori'=>$b['cat'],'kabupaten'=>$b['kabupaten'],'status'=>$b['status'],'dibuat'=>$b['created_at']]];}
 else json_out(['ok'=>false,'error'=>'layer harus bank, fasilitas, atau laporan'],400);
 while(ob_get_level())ob_end_clean();header('Content-Type: application/geo+json; charset=utf-8');header('Content-Disposition: attachment; filename="ecotrack_'.$layer.'.geojson"');header('Cache-Control: public, max-age=0, s-maxage=120, stale-while-revalidate=600');
 echo json_encode(['type'=>'FeatureCollection','name'=>"ecotrack_$layer",'features'=>$f],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
