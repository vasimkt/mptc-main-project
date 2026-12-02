<?php
/**
 * Secondary pill navigation shared across Administration pages.
 * Uses $adminLinks and $currentSubNav initialized in includes/header.php.
 */
if (!empty($adminLinks)):
?>
<nav class="subnav-bar" aria-label="Administration sections">
    <ul class="subnav-list">
        <?php foreach ($adminLinks as $key => $item): ?>
            <li>
                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>" <?= ($currentSubNav ?? '') === $key ? 'aria-current="page"' : '' ?>>
                    <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>
<?php endif; ?>
