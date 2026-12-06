<?php
/** ESCO 管理記録 — small shared helpers; all DB statements use parameters. */
function mr_admin():bool {return (user()['role']??'')==='admin';}
/** Dedicated JP / VI labels for management records; never mix languages in a single label. */
function mr_lang():string {return function_exists('lang') && lang()==='ja'?'ja':'vi';}
function mr_t(string $key):string {
 static $labels=[
 'title'=>['Nhật ký quản lý','管理記録'],
 'list'=>['Danh sách ghi nhận','管理記録一覧'],
 'list_intro'=>['Ghi nhận tư vấn, xử lý và kết quả trong nội bộ ESCO.','ESCO内部の相談・対応・結果を記録します。'],
 'statistics'=>['Thống kê quản lý','管理記録の統計'],
 'stats_intro'=>['Thống kê theo doanh nghiệp và người phụ trách, bao gồm dữ liệu mẫu.','企業・担当者別の集計です。サンプルデータも含まれます。'],
 'comments'=>['Quản lý bình luận','コメント管理'],
 'comments_intro'=>['Admin quản lý tất cả; Mod chỉ sửa, xóa bình luận của mình.','Adminは全件、Modは自分のコメントのみ編集・削除できます。'],
 'date'=>['Ngày tư vấn','相談日付'], 'company'=>['Doanh nghiệp','企業名'],
 'person'=>['Người phụ trách','担当者氏名'], 'subject'=>['Đối tượng','対象者'],
 'who'=>['Người yêu cầu','誰が'], 'category'=>['Phân loại tư vấn','相談区分'],
 'status'=>['Trạng thái xử lý','対応状態'], 'urgency'=>['Mức khẩn cấp','緊急度'],
 'completion'=>['Ngày hoàn thành','完了日'], 'author'=>['Người ghi nhận','記録者'],
 'content'=>['Nội dung xử lý','対応内容'], 'result'=>['Kết quả xử lý','対応結果'],
 'followup'=>['Hướng xử lý tiếp theo','今後対応'],
 'action'=>['Thao tác','操作'], 'search'=>['Tìm kiếm','検索'],
 'search_placeholder'=>['Tên đối tượng, nội dung, doanh nghiệp...','対象者・内容・企業名など'],
 'all_companies'=>['Tất cả doanh nghiệp','すべての企業'],
 'all_people'=>['Tất cả người phụ trách','すべての担当者'],
 'all_states'=>['Tất cả trạng thái','すべての状態'],
 'all'=>['Tất cả','すべて'], 'reset'=>['Xóa bộ lọc','絞り込み解除'],
 'total'=>['Tổng','合計'], 'total_records'=>['Tổng ghi nhận','記録総数'],
 'completed'=>['Đã hoàn thành','完了'], 'in_progress'=>['Đang xử lý','対応中'],
 'high_urgency'=>['Khẩn cấp cao','緊急度：高'],
 'new_record'=>['Thêm ghi nhận','新規登録'], 'edit_record'=>['Sửa ghi nhận','記録を編集'],
 'save_record'=>['Lưu ghi nhận','記録を保存'], 'cancel'=>['Hủy','キャンセル'],
 'view'=>['Xem','詳細'], 'edit'=>['Sửa','編集'], 'delete'=>['Xóa','削除'],
 'back'=>['Quay lại','戻る'], 'send'=>['Gửi bình luận','コメントを投稿'],
 'write_comment'=>['Viết bình luận','コメントを入力'],
 'comment_placeholder'=>['Nhập nội dung bình luận nội bộ...','社内コメントを入力してください...'],
 'no_comments'=>['Chưa có bình luận.','コメントはまだありません。'],
 'comment_count'=>['Bình luận','コメント'], 'comment_text'=>['Nội dung bình luận','コメント内容'],
 'comment_author'=>['Người gửi','投稿者'], 'comment_date'=>['Ngày gửi','投稿日時'],
 'record'=>['Ghi nhận','管理記録'], 'comment_edit'=>['Sửa bình luận','コメントを編集'],
 'comment_save'=>['Lưu','保存'], 'legacy_user'=>['Tài khoản cũ','旧アカウント'],
 'record_id'=>['ID ghi nhận','管理記録ID'],
 'empty'=>['Không có dữ liệu phù hợp.','該当するデータがありません。'],
 'no_link'=>['Chưa liên kết','未連携'], 'not_selected'=>['Chưa chọn','未選択'],
 'example'=>['Ví dụ: NGUYEN VAN A','例：NGUYEN VAN A'],
 'note_completed'=>['Bắt buộc khi trạng thái Đã xong','完了の場合は必須'],
 'sample'=>['MẪU','サンプル'],
 'sample_note'=>['MẪU là dữ liệu minh họa, không phải vụ việc thật.','サンプルは架空データであり、実際の案件ではありません。'],
 'page'=>['Trang','ページ'], 'previous'=>['Trước','前へ'], 'next'=>['Sau','次へ'],
 'confirm_delete_record'=>['Xóa ghi nhận và toàn bộ bình luận liên quan?','記録と関連コメントをすべて削除しますか？'],
 'confirm_delete_comment'=>['Xóa bình luận này?','このコメントを削除しますか？'],
 'filter_month'=>['Theo tháng','月別'], 'filter_all'=>['Toàn kỳ','全期間'],
 'select_month'=>['Chọn tháng','対象月'], 'apply'=>['Áp dụng','表示'],
 'by_company'=>['Thống kê theo doanh nghiệp','企業別集計'],
 'by_person'=>['Thống kê theo người phụ trách','担当者別集計'],
 'chart_category'=>['Tỷ lệ theo phân loại tư vấn','相談区分の割合'],
 'chart_status'=>['Tỷ lệ theo trạng thái xử lý','対応状態の割合'],
 'chart_urgency'=>['Tỷ lệ theo mức khẩn cấp','緊急度の割合'],
 'chart'=>['Biểu đồ','グラフ'], 'share'=>['Tỷ lệ','割合'],
 'no_pie'=>['Chưa có dữ liệu trong kỳ này.','この期間のデータはありません。'],
 'record_not_found'=>['Không tìm thấy ghi nhận.','記録が見つかりません。'],
 'comment_not_found'=>['Bình luận không tồn tại.','コメントが見つかりません。'],
 'bad_id'=>['ID không hợp lệ.','IDが正しくありません。'],
 'invalid_data'=>['Vui lòng kiểm tra dữ liệu.','入力内容を確認してください。'],
 'missing_relation'=>['Doanh nghiệp hoặc người phụ trách không tồn tại.','企業または担当者が存在しません。'],
 'missing_done_date'=>['Vui lòng nhập ngày hoàn thành.','完了日を入力してください。'],
 'only_admin_delete'=>['Chỉ Admin được xóa ghi nhận.','管理者のみ記録を削除できます。'],
 'invalid_action'=>['Tác vụ không hợp lệ.','無効な操作です。'],
 'comment_limit'=>['Bình luận phải từ 1 đến 3000 ký tự.','コメントは1〜3000文字で入力してください。'],
 'comment_own'=>['Chỉ có thể sửa bình luận của chính mình.','自分のコメントのみ編集できます。'],
 'db_save_error'=>['Không thể lưu dữ liệu. Vui lòng thử lại.','データを保存できませんでした。再度お試しください。'],
 'db_comment_error'=>['Không thể lưu bình luận.','コメントを保存できませんでした。'],
 'content_too_long'=>['Nội dung quá dài (tối đa 40 KB).','内容が長すぎます（最大40KB）。'],
 'sort_asc'=>['Sắp xếp tăng dần','昇順'], 'sort_desc'=>['Sắp xếp giảm dần','降順'],
 'who_trainee'=>['Thực tập sinh','技能実習生'],
 'who_tokutei'=>['Kỹ năng đặc định','特定技能'],
 'who_company'=>['Doanh nghiệp','企業'], 'who_other'=>['Khác','その他'],
 'cat_work'=>['Công việc','仕事'], 'cat_health'=>['Sức khỏe','健康'],
 'cat_life'=>['Cuộc sống','生活'], 'cat_other'=>['Khác','その他'],
 'state_new'=>['Mới','新規'], 'state_progress'=>['Đang tiến hành','対応中'],
 'state_done'=>['Đã xong','完了'],
 'urg_high'=>['Cao','高'], 'urg_medium'=>['Trung bình','中'], 'urg_low'=>['Thấp','低'],
 'bold'=>['In đậm','太字'], 'italic'=>['In nghiêng','斜体'],
 'underline'=>['Gạch chân','下線'], 'bullets'=>['Danh sách chấm','箇条書き'],
 'numbers'=>['Danh sách số','番号付きリスト'],
 'input_hint'=>['Nhập nội dung...','内容を入力してください...']
 ];
 if(!isset($labels[$key]))return $key;
 return $labels[$key][mr_lang()==='ja'?1:0];
}
function mr_opts():array {return [
 'who'=>['trainee'=>mr_t('who_trainee'),'tokutei'=>mr_t('who_tokutei'),'company'=>mr_t('who_company'),'other'=>mr_t('who_other')],
 'category'=>['work'=>mr_t('cat_work'),'health'=>mr_t('cat_health'),'life'=>mr_t('cat_life'),'other'=>mr_t('cat_other')],
 'status'=>['new'=>mr_t('state_new'),'progress'=>mr_t('state_progress'),'done'=>mr_t('state_done')],
 'urgency'=>['high'=>mr_t('urg_high'),'medium'=>mr_t('urg_medium'),'low'=>mr_t('urg_low')]
 ];}
function mr_label(string $type,?string $key):string {$a=mr_opts();return $a[$type][(string)$key]??(string)$key;}
function mr_valid_date(string $v,bool $optional=false):bool {
 if($v==='')return $optional;
 if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))return false;
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);return $d && $d->format('Y-m-d')===$v;
}
function mr_clean_html(string $raw):string {
 if(strlen($raw)>40000)throw new RuntimeException(mr_t('content_too_long')); 
 $raw=preg_replace('~<\s*(script|style|iframe|object|svg|math)\b[^>]*>.*?<\s*/\s*\1\s*>~is','',$raw)??$raw;
 // Only formatting tags with no attributes. Scripts/iframes/styles are ignored entirely.
 if(!class_exists('DOMDocument')){
  // Safe fallback for free hosting without ext-dom: tokenize markup and re-emit only exact known tags, never attributes.
  $parts=preg_split('~(<[^>]*>)~us',$raw,-1,PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY);
  if($parts===false)return nl2br(e(strip_tags($raw)));
  $out='';$allowed=['p','div','br','strong','b','em','i','u','ul','ol','li'];
  foreach($parts as $part){
   if(preg_match('~^<\s*(/?)\s*([a-z][a-z0-9]*)\b[^>]*>$~iu',$part,$m) && in_array(strtolower($m[2]),$allowed,true)){
    $tag=strtolower($m[2]);$tag=match($tag){'div'=>'p','b'=>'strong','i'=>'em',default=>$tag};
    $out.=($tag==='br'?'<br>':'<'.($m[1]?'/' : '').$tag.'>');
   }else if(!str_starts_with($part,'<')){$out.=e($part);}
  }
  return trim($out);
 }
 $prev=libxml_use_internal_errors(true);
 try {
  $doc=new DOMDocument('1.0','UTF-8');
  $doc->loadHTML('<?xml encoding="utf-8"?><div id="mr-root">'.$raw.'</div>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
  $roots=$doc->getElementsByTagName('div');$root=$roots->item(0);
  if(!$root)return '';
  $allowed=['p'=>true,'div'=>true,'br'=>true,'strong'=>true,'b'=>true,'em'=>true,'i'=>true,'u'=>true,'ul'=>true,'ol'=>true,'li'=>true];
  $drop=['script'=>true,'style'=>true,'iframe'=>true,'object'=>true,'svg'=>true,'math'=>true,'form'=>true,'input'=>true,'video'=>true,'audio'=>true];
  $walk=function($node)use(&$walk,$allowed,$drop):string {
   if($node->nodeType===XML_TEXT_NODE)return e($node->nodeValue);
   if($node->nodeType!==XML_ELEMENT_NODE)return '';
   $tag=strtolower($node->nodeName);
   if(isset($drop[$tag]))return '';
   $inside='';foreach($node->childNodes as $child)$inside.=$walk($child);
   if($tag==='br')return '<br>';
   if(!isset($allowed[$tag]))return $inside;
   $tag=match($tag){'div'=>'p','b'=>'strong','i'=>'em',default=>$tag};
   return '<'.$tag.'>'.$inside.'</'.$tag.'>';
  };
  $out='';foreach($root->childNodes as $child)$out.=$walk($child);
  return trim($out);
 }finally {libxml_clear_errors();libxml_use_internal_errors($prev);}
}
function mr_company_list(PDO $pdo):array {return $pdo->query('SELECT id,name FROM mg_companies ORDER BY display_order,id LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC);}
function mr_contact_list(PDO $pdo):array {return $pdo->query('SELECT id,name FROM mg_company_contacts ORDER BY name,id LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC);}
function mr_link_exists(PDO $pdo,string $table,int $id):bool {
 if($id===0)return true;
 $q=$pdo->prepare('SELECT id FROM '.$table.' WHERE id=? LIMIT 1');$q->execute([$id]);return (bool)$q->fetchColumn();
}
function mr_status_class(string $code):string {return 'mr-state-'.(in_array($code,['new','progress','done'],true)?$code:'new');}
