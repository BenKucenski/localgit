<?php
declare(strict_types=1);

// Top of every /repo view: title, tabs and the branch/tag picker.
// $tab is "code", "history", "refs" or ""; $pickerPage is the page the picker reloads, or null.

use common\web\Html;
use common\web\RepoPage;

/* @var string $tab */
/* @var string|null $pickerPage */
?>
<p class="crumbs"><a href="/dashboard">Dashboard</a> /</p>
<h1><?= Html::E(RepoPage::$Name) ?></h1>
<nav class="tabs">
    <?php foreach (['code' => ['', 'Code'], 'history' => ['history', 'History'], 'refs' => ['refs', 'Branches & tags']] as $key => [$page, $label]) { ?>
        <a href="<?= Html::E(RepoPage::Url($page, $key === 'refs' ? [] : ['ref' => RepoPage::$Ref])) ?>"
            <?= $tab === $key ? 'class="active" aria-current="page"' : '' ?>><?= Html::E($label) ?></a>
    <?php } ?>
</nav>

<?php if ($pickerPage !== null && RepoPage::$Commit !== null) {
    $known = in_array(RepoPage::$Ref, RepoPage::$BranchNames, true) || in_array(RepoPage::$Ref, RepoPage::$TagNames, true); ?>
    <form method="get" action="<?= $pickerPage === '' ? '/repo' : '/repo/' . $pickerPage ?>" class="row picker">
        <input type="hidden" name="name" value="<?= Html::E(RepoPage::$Name) ?>">
        <label for="ref">Branch or tag</label>
        <select id="ref" name="ref">
            <?php if (!$known) { ?>
                <option selected value="<?= Html::E(RepoPage::$Ref) ?>"><?= Html::E(substr(RepoPage::$Ref, 0, 40)) ?></option>
            <?php } ?>
            <?php foreach (['Branches' => RepoPage::$BranchNames, 'Tags' => RepoPage::$TagNames] as $group => $names) {
                if ($names) { ?>
                    <optgroup label="<?= $group ?>">
                        <?php foreach ($names as $i => $option) {
                            // a tag with a branch's name would open the branch, so it isn't offered twice
                            if ($group === 'Tags' && in_array($option, RepoPage::$BranchNames, true)) {
                                continue;
                            } ?>
                            <option value="<?= Html::E($option) ?>" <?= $option === RepoPage::$Ref ? 'selected' : '' ?>><?= Html::E($option) ?></option>
                        <?php } ?>
                    </optgroup>
                <?php }
            } ?>
        </select>
        <button type="submit">Show</button>
    </form>
<?php } ?>
