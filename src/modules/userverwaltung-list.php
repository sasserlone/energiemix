<?php

declare(strict_types=1);
?>
<div class="account-list">
    <?php foreach ($accounts as $account): ?>
        <?php $ownAccount = (int) $account['id'] === Auth::userId(); ?>
        <details class="account-item">
            <summary>
                <strong><?= View::e($account['username']) ?></strong>
                <span><?= View::e(UserAction::ROLES[$account['role']]) ?><?= $ownAccount ? ' · Eigenes Konto' : '' ?></span>
            </summary>
            <form method="post" action="/?modul=userverwaltung" class="account-form account-grid">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>">
                <label>
                    E-Mail-Adresse
                    <input type="email" name="email" required maxlength="190"
                        value="<?= View::e($account['email']) ?>" autocomplete="off">
                </label>
                <label>
                    Neues Passwort (optional)
                    <input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password">
                </label>
                <?php if (!$ownAccount): ?>
                    <label>
                        Rolle
                        <select name="role">
                            <?php foreach (UserAction::ROLES as $role => $label): ?>
                                <option value="<?= View::e($role) ?>" <?= $role === $account['role'] ? 'selected' : '' ?>>
                                    <?= View::e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <button type="submit" name="action" value="update">Speichern</button>
            </form>
            <p class="account-meta">
                Angelegt <?= View::e($account['created_at']) ?> ·
                Letzte Anmeldung <?= View::e($account['last_login'] ?? '–') ?>
            </p>
        </details>
    <?php endforeach; ?>
</div>
