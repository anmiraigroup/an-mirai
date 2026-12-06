<?php
return [
 'title'=>'システムバックアップ',
 'description'=>'ウェブサイトのファイル、アップロード済み画像、MySQLデータをまとめてZIPで直接ダウンロードします。サーバーにZIPを残しません。',
 'includes_title'=>'バックアップ内容',
 'includes'=>'website/：config.phpや画像を含む稼働中のサイトファイル。database/database.sql：MySQLテーブル構造およびデータ。',
 'excludes'=>'storage/updates、storage/backups 内の過去の一時バックアップ、および .git は除外します。',
 'warning'=>'重要：ZIPには設定上の秘密情報や個人情報が含まれます。HTTPSを使用し、安全な場所に保管してください。第三者に共有しないでください。',
 'acknowledge'=>'機密情報を含むことを理解した上で、自分の端末へダウンロードします。',
 'download'=>'ZIPを作成してダウンロード',
 'limitations'=>'InfinityFreeにはリソース制限があります。ファイルやDBが大きい場合は完了しない可能性があります。その場合はFTPとphpMyAdminで個別にバックアップしてください。ZIP内のwebsite/とdatabase/database.sqlをご確認ください。',
 'confirm_required'=>'バックアップ前に確認してください。',
 'https_only'=>'HTTPS接続でのみバックアップできます。',
];
