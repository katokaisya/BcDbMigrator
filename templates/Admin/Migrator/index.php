<?php
/**
 * @var \BaserCore\View\BcAdminAppView $this
 * @var string $log
 */
?>


<script>
  $(function () {
    $("#BtnUpload").click(function () {
      $.bcUtil.showLoader();
    });
  });
</script>

<p>baserCMS 3系（3.0.9 以上）のバックアップ（zip）を、baserCMS 5系の「データメンテナンス」で復元できる形に変換します。</p>
<p>4系のバックアップは 5.2.x ブランチの BcDbMigrator を使用してください。</p>
<p>変換の報告（件数・警告・移さなかった表・文字が欠けた可能性・重点 QC のページなど）は、ダウンロードした zip の中の <code>_migration/</code> フォルダにあります。復元の前に確認してください。</p>
<p>baserCMS 3系のパスワードをそのまま引き継ぎたい場合は、<code>/config/.env</code> に以下の設定を追加してください。</p>
<pre>
export HASH_TYPE="sha1"
</pre>

<?php if (!empty($noticeMessage[0])): ?>
  <section class="bca-section">
    <p><?php echo implode('</li><li>', $noticeMessage) ?></p>
  </section>
<?php endif ?>

<?php echo $this->BcAdminForm->create(null, ['type' => 'file']) ?>

<section class="bca-section">
  <table class="bca-form-table" id="ListTable">
    <tr>
      <th class="bca-form-table__label">
        <?php echo $this->BcAdminForm->label('encoding', '文字コード') ?>
      </th>
      <td class="bca-form-table__input">
        <?php echo $this->BcAdminForm->control('encoding', ['type' => 'radio', 'options' => ['SJIS' => 'SJIS（3系の管理画面のバックアップ）', 'UTF-8' => 'UTF-8（3系の書き出しスクリプトの zip）'], 'value' => 'SJIS']) ?>
        <?php echo $this->BcAdminForm->error('encoding') ?>
      </td>
    </tr>
    <tr>
      <th class="bca-form-table__label">
        <?php echo $this->BcAdminForm->label('backup', 'バックアップファイル') ?>
      </th>
      <td class="bca-form-table__input">
        <?php echo $this->BcAdminForm->control('backup', ['type' => 'file']) ?>
        <?php echo $this->BcAdminForm->error('backup') ?>
      </td>
    </tr>
  </table>
</section>

<section class="bca-actions">
  <div class="bca-actions__main">
    <?php echo $this->BcAdminForm->submit('アップロード', [
      'div' => false,
      'class' => 'bca-btn bca-actions__item',
      'id' => 'BtnUpload',
      'data-bca-btn-type' => "save",
      'data-bca-btn-size' => "lg",
      'data-bca-btn-width' => "lg"
    ]) ?>
  </div>
  <div class="bca-actions__sub">
    <?php if ($this->getRequest()->getSession()->read('BcDbMigrator.file')): ?>
      　<?php $this->BcBaser->link('ダウンロード', ['action' => 'download'], ['class' => 'bca-btn']) ?>
    <?php endif ?>
  </div>
</section>

<?php echo $this->BcAdminForm->end() ?>

<section class="bca-section">
  <h2 class="bca-main__heading" data-bca-heading-size="lg">マイグレーションログ</h2>
</section>

<section class="bca-section">
  <?php echo $this->BcAdminForm->control('log', [
    'type' => 'textarea',
    'rows' => 10, 'value' => $log,
    'readonly' => 'readonly',
  ]) ?>
</section>

