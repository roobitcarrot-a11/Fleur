<nav class="breadcrumbs" aria-label="<?= htmlspecialchars(t('nav.preferences'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <a href="/"><?= htmlspecialchars(t('nav.catalogue'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
    <span aria-hidden="true">/</span>
    <span><?= htmlspecialchars(t('nav.preferences'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
</nav>

<section class="form-panel narrow-panel">
    <p class="eyebrow"><?= htmlspecialchars(t('nav.preferences'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <h1><?= htmlspecialchars(t('preferences.title'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
    <form action="/preferences" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

        <label for="langue"><?= htmlspecialchars(t('preferences.language'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
        <select id="langue" name="langue" required>
            <option value="fr" <?= $preferences['langue'] === 'fr' ? 'selected' : '' ?>><?= htmlspecialchars(t('preferences.french'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></option>
            <option value="en" <?= $preferences['langue'] === 'en' ? 'selected' : '' ?>><?= htmlspecialchars(t('preferences.english'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></option>
        </select>

        <fieldset>
            <legend><?= htmlspecialchars(t('preferences.notifications'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></legend>
            <input type="hidden" name="notifications_active" value="0">
            <label class="confirm-label">
                <input type="checkbox" name="notifications_active" value="1" <?= $preferences['notifications_active'] ? 'checked' : '' ?>>
                <?= htmlspecialchars(t('preferences.notifications'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
            </label>
            <small><?= htmlspecialchars(t('preferences.notifications_help'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small>
        </fieldset>

        <button type="submit" class="button-link"><?= htmlspecialchars(t('preferences.save'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>
</section>
