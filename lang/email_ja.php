<?php
return [
  'activation_subject'=>'{{site_name}} - アカウント有効化',
  'activation_heading'=>'メールアドレスを確認してください',
  'activation_message'=>"{{full_name}} 様\n{{site_name}} への会員登録ありがとうございます。下のボタンからアカウントを有効化してください。",
  'activation_button'=>'アカウントを有効化',
  'activation_footer'=>"リンクの有効期限は{{expires_hours}}時間です。お心当たりがない場合は、このメールを破棄してください。",
  'activation_link_help'=>'ボタンを開けない場合は、次のリンクをブラウザーに貼り付けてください。',
  'reset_subject'=>'{{site_name}} - パスワード再設定',
  'reset_body'=>"{{minutes}}分以内に次のリンクから新しいパスワードを設定してください。\n{{reset_url}}\n\n再設定を依頼していない場合は、このメールを破棄してください。",
  'login_2fa_subject'=>'{{site_name}} - ログイン確認コード',
  'login_2fa_body'=>"AnMiraiのログイン確認コードは {{code}} です。\n\nコードの有効期限は{{minutes}}分です。このコードを他人に教えないでください。ログインを試みていない場合は、このメールを破棄してください。"
];

