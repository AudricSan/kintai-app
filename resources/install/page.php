<?php

/**
 * Gabarit de l'installateur web (rendu par App\Install\Page, sans Laravel). Variables : $vue, $t (traduction), $e (échappement),
 * $langue, $css, plus celles de la vue. Aucun script, aucun style inline, aucune valeur secrète réaffichée.
 *
 * @var string $vue
 * @var callable $t
 * @var callable $e
 * @var string $langue
 * @var string $css
 */
$champ = static function (string $nom, string $libelle, string $type = 'text', string $aide = '') use ($t, $e, &$valeurs, &$erreurs): void {
    $valeur = in_array($type, ['password'], true) ? '' : (string) ($valeurs[$nom] ?? '');
    $erreur = $erreurs[$nom] ?? null;
    echo '<div class="field">';
    echo '<label for="', $e($nom), '">', $e($t($libelle)), '</label>';
    echo '<input id="', $e($nom), '" name="', $e($nom), '" type="', $e($type), '" value="', $e($valeur), '" autocomplete="off"';
    echo $erreur !== null ? ' aria-invalid="true" aria-describedby="err-'.$e($nom).'"' : '', '>';
    if ($aide !== '') {
        echo '<small>', $e($t($aide)), '</small>';
    }
    if ($erreur !== null) {
        echo '<p id="err-', $e($nom), '" role="alert">', $e($t($erreur)), '</p>';
    }
    echo '</div>';
};
?>
<!DOCTYPE html>
<html lang="<?= $e($langue) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $e($t('install.title')) ?></title>
    <?php if ($css !== '') { ?>
    <link rel="stylesheet" href="<?= $e($css) ?>">
    <?php } ?>
</head>
<body>
<header class="site-header">
    <span class="site-header__brand">Kintai</span>
    <nav class="site-header__tools" aria-label="<?= $e($t('install.language')) ?>">
        <?php foreach (['fr' => 'Français', 'en' => 'English', 'ja' => '日本語'] as $code => $nom) { ?>
            <a href="?lang=<?= $e($code) ?>"<?= $code === $langue ? ' aria-current="true"' : '' ?>><?= $e($nom) ?></a>
        <?php } ?>
    </nav>
</header>

<main class="site-main">
<?php if ($vue === 'verrouille') { ?>
    <h1><?= $e($t('install.locked_title')) ?></h1>
    <p><?= $e($t('install.locked_text')) ?></p>

<?php } elseif ($vue === 'csrf') { ?>
    <h1><?= $e($t('install.csrf_title')) ?></h1>
    <p><?= $e($t('install.csrf_text')) ?></p>
    <p><a class="button" href="install.php"><?= $e($t('install.back')) ?></a></p>

<?php } elseif ($vue === 'termine') { ?>
    <h1><?= $e($t('install.done_title')) ?></h1>
    <p><?= $e($t('install.done_text')) ?></p>
    <p role="status"><?= $e($t('install.license_result_'.$licence)) ?></p>
    <p><strong><?= $e($t('install.done_delete')) ?></strong></p>
    <p><a class="button" href="<?= $e($connexion) ?>"><?= $e($t('install.done_login')) ?></a></p>

<?php } else { ?>
    <h1><?= $e($t('install.title')) ?></h1>
    <p><?= $e($t('install.intro')) ?></p>

    <section aria-labelledby="req">
        <h2 id="req"><?= $e($t('install.requirements')) ?></h2>
        <table class="table">
            <tbody>
            <?php foreach ($prerequis as $ligne) { ?>
                <tr>
                    <th scope="row"><?= $e($t('install.req_'.preg_replace('/^ext_.*/', 'extension', $ligne['cle']))) ?> <code><?= $e($ligne['detail']) ?></code></th>
                    <td><?= $ligne['ok'] ? $e($t('install.req_ok')) : $e($t($ligne['critique'] ? 'install.req_fail' : 'install.req_warn')) ?></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
        <?php if ($bloque) { ?>
            <p role="alert"><?= $e($t('install.req_blocked')) ?></p>
        <?php } ?>
    </section>

    <?php if (! $bloque) { ?>
    <?php if (isset($erreurs['general'])) { ?>
        <p role="alert"><?= $e($t($erreurs['general'])) ?></p>
    <?php } ?>

    <form method="post" action="install.php" autocomplete="off">
        <input type="hidden" name="_jeton" value="<?= $e($jeton) ?>">

        <fieldset>
            <legend><?= $e($t('install.section_language')) ?></legend>
            <div class="field">
                <label for="langue"><?= $e($t('install.language')) ?></label>
                <select id="langue" name="langue">
                    <?php foreach (['fr' => 'Français', 'en' => 'English', 'ja' => '日本語'] as $code => $nom) { ?>
                        <option value="<?= $e($code) ?>"<?= ($valeurs['langue'] ?? 'fr') === $code ? ' selected' : '' ?>><?= $e($nom) ?></option>
                    <?php } ?>
                </select>
            </div>
        </fieldset>

        <fieldset>
            <legend><?= $e($t('install.section_database')) ?></legend>
            <div class="field">
                <label for="base"><?= $e($t('install.db_driver')) ?></label>
                <select id="base" name="base">
                    <option value="sqlite"<?= ($valeurs['base'] ?? '') === 'sqlite' ? ' selected' : '' ?>>SQLite</option>
                    <option value="mysql"<?= ($valeurs['base'] ?? '') === 'mysql' ? ' selected' : '' ?>>MySQL / MariaDB</option>
                </select>
                <?php if (isset($erreurs['base'])) { ?><p role="alert"><?= $e($t($erreurs['base'])) ?></p><?php } ?>
            </div>
            <p><?= $e($t('install.db_help')) ?></p>
            <?php
            $champ('db_hote', 'install.db_host');
        $champ('db_port', 'install.db_port');
        $champ('db_nom', 'install.db_name');
        $champ('db_utilisateur', 'install.db_user');
        $champ('db_mot_de_passe', 'install.db_password', 'password');
        ?>
        </fieldset>

        <fieldset>
            <legend><?= $e($t('install.section_app')) ?></legend>
            <?php $champ('app_url', 'install.app_url', 'text', 'install.app_url_help'); ?>
        </fieldset>

        <fieldset>
            <legend><?= $e($t('install.section_owner')) ?></legend>
            <?php
        $champ('organisation_nom', 'install.organization');
        $champ('proprietaire_nom', 'install.owner_name');
        $champ('proprietaire_email', 'install.owner_email', 'email');
        $champ('mot_de_passe', 'install.owner_password', 'password', 'install.owner_password_help');
        $champ('mot_de_passe_confirmation', 'install.owner_password_confirm', 'password');
        ?>
        </fieldset>

        <fieldset>
            <legend><?= $e($t('install.section_license')) ?></legend>
            <p><?= $e($t('install.license_help')) ?></p>
            <?php $champ('licence_cle', 'install.license_key'); ?>
        </fieldset>

        <button class="button" type="submit"><?= $e($t('install.submit')) ?></button>
    </form>
    <?php } ?>
<?php } ?>
</main>
</body>
</html>
