# baserCMS 3 系の書き出しシェル

baserCMS 3 系（3.0.9 以上）のデータを、BcDbMigrator（5.4.x-legacy）で変換する zip に書き出すシェルです。

管理画面の「データメンテナンス」のバックアップと同じ形（直下に `baser/` と `plugin/`）で書き出します。違いは次の 2 つです。

| | 管理画面のバックアップ | このシェル |
| --- | --- | --- |
| CSV の文字コード | SJIS（SJIS に無い文字は `?` に化ける） | UTF-8（化けない） |
| プラグインの表 | プラグインの一覧に載っているものだけ | プラグインの接続の表をすべて |

管理画面のバックアップでも変換できますが、SJIS に無い文字（丸付き数字の一部・旧字体・絵文字など）は戻せません。変換の報告の「文字が欠けた可能性」に載った値は、手で直すことになります。本番の移行では、このシェルで書き出してください。

## 使い方

1. `BcDbMigratorExportShell.php` を 3 系のサイトの `app/Console/Command/` に置きます（フォルダが無ければ作ります）。
2. `<root>`（`lib/` と `app/` が並ぶフォルダ）に移り、`-app` に `app` フォルダの絶対パスを渡して実行します。PHP は、そのサイトを Web で動かしている版を使います。

   ```bash
   cd <root>
   HTTP_HOST=<サイトのホスト名> php -d date.timezone=Asia/Tokyo lib/Cake/Console/cake.php -app "$PWD/app" bc_db_migrator_export /path/to/baser3_export.zip
   ```

   - `HTTP_HOST`：3 系の `app/Config/install.php` がサイトの URL を組むのに読みます。コマンドラインには無いので渡します（例：`example.com`、`localhost:8888`）。書き出す中身には影響しません
   - `date.timezone`：php.ini に設定が無いと、警告が出て止まることがあります
   - 何も表示されずに終わるときは、`-d display_errors=1 -d error_reporting=-1` を足すとエラーが出ます

3. 最後に「書き出しました」と表示され、zip ができたことを確かめてから、`app/Console/Command/BcDbMigratorExportShell.php` を消します。（実行と同じコマンドの並びで消すと、失敗したときに置き直すことになります。）
4. 5 系で、文字コードに UTF-8 を指定して変換します。

   ```bash
   bin/cake bc_db_migrator /path/to/baser3_export.zip --encoding UTF-8
   ```

   管理画面で変換するときは、文字コードの「UTF-8（3系の書き出しスクリプトの zip）」を選びます。

## 注意

- 出力先のフォルダは書き込めるところを指定してください。作業用に `app/tmp/bc_db_migrator_export/` を使い、終わったら消します。
- 書き出した zip には、ユーザーのメールアドレス・パスワードのハッシュ・メールフォームの受信データが入ります。扱いには注意してください。
