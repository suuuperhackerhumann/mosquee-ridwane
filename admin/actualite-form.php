<?php
require_once __DIR__ . '/../config/config.php';
requireAdminPermission('actualites');

$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actu = ['titre' => '', 'resume' => '', 'contenu' => '', 'image' => '', 'categorie_id' => '', 'statut' => 'publie'];

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM actualites WHERE id = ?");
    $stmt->execute([$id]);
    $trouve = $stmt->fetch();
    if ($trouve) $actu = $trouve;
}

$categories = $pdo->query("SELECT * FROM categories WHERE type='actualite' ORDER BY nom")->fetchAll();
$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $actu['titre'] = trim($_POST['titre'] ?? '');
    $actu['resume'] = trim($_POST['resume'] ?? '');
    $actu['contenu'] = trim($_POST['contenu'] ?? '');
    $actu['categorie_id'] = (int)($_POST['categorie_id'] ?? 0) ?: null;
    $actu['statut'] = in_array($_POST['statut'] ?? '', ['publie', 'brouillon'], true) ? $_POST['statut'] : 'publie';
    $supprimerVideo = ($_POST['supprimer_video'] ?? '') === '1';

    if ($actu['titre'] === '' || $actu['contenu'] === '') {
        $erreur = "Le titre et le contenu sont obligatoires.";
    } else {
        $imageUpload = $_FILES['image'] ?? null;
        $videoUpload = $_FILES['video'] ?? null;
        $extensionImage = null;
        $extensionVideo = null;
        $nomImageTeleverse = null;
        $nomVideoTeleversee = null;

        if ($imageUpload && !is_array($imageUpload)) {
            $erreur = "La sélection de l'image est invalide.";
        } elseif ($imageUpload && ($imageUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (
                !isset($imageUpload['name'], $imageUpload['tmp_name'], $imageUpload['size'], $imageUpload['error'])
                || !is_string($imageUpload['name'])
                || !is_string($imageUpload['tmp_name'])
                || !is_int($imageUpload['size'])
                || !is_int($imageUpload['error'])
            ) {
                $erreur = "La sélection de l'image est invalide.";
            } elseif ($imageUpload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($imageUpload['tmp_name'])) {
                $erreur = "L'image n’a pas pu être téléversée. Vérifiez le fichier et réessayez.";
            } elseif ($imageUpload['size'] > MAX_UPLOAD_FILE_SIZE) {
                $erreur = "L'image ne doit pas dépasser 100 Mo.";
            } else {
                $extensionImage = strtolower(pathinfo($imageUpload['name'], PATHINFO_EXTENSION));
                if (!in_array($extensionImage, ['jpg','jpeg','png','webp'], true) || @getimagesize($imageUpload['tmp_name']) === false) {
                    $erreur = "Format d'image non supporté (jpg, png ou webp uniquement).";
                }
            }
        }

        if (!$erreur && $videoUpload && !is_array($videoUpload)) {
            $erreur = 'La sélection de la vidéo est invalide.';
        } elseif (!$erreur && $videoUpload && ($videoUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (
                !isset($videoUpload['name'], $videoUpload['tmp_name'], $videoUpload['size'], $videoUpload['error'])
                || !is_string($videoUpload['name'])
                || !is_string($videoUpload['tmp_name'])
                || !is_int($videoUpload['size'])
                || !is_int($videoUpload['error'])
            ) {
                $erreur = 'La sélection de la vidéo est invalide.';
            } elseif ($videoUpload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($videoUpload['tmp_name'])) {
                $erreur = "La vidéo n’a pas pu être téléversée. Vérifiez le fichier et réessayez.";
            } elseif ($videoUpload['size'] > MAX_UPLOAD_FILE_SIZE) {
                $erreur = 'La vidéo ne doit pas dépasser 100 Mo.';
            } else {
                $extensionVideo = strtolower(pathinfo($videoUpload['name'], PATHINFO_EXTENSION));
                $typesVideo = ['mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg', 'ogg' => 'video/ogg'];
                $mimeVideo = (new finfo(FILEINFO_MIME_TYPE))->file($videoUpload['tmp_name']);
                if (!isset($typesVideo[$extensionVideo]) || $mimeVideo !== $typesVideo[$extensionVideo]) {
                    $erreur = 'Format vidéo invalide. Formats acceptés : MP4, WebM ou OGG.';
                }
            }
        }

        if (!$erreur) {
            $dossierUploads = __DIR__ . '/../assets/uploads';
            if (($extensionImage !== null || $extensionVideo !== null) && (!is_dir($dossierUploads) || !is_writable($dossierUploads))) {
                $erreur = 'Le dossier de téléversement est indisponible.';
            } else {
                if ($extensionImage !== null) {
                    $nomImageTeleverse = 'actu-' . bin2hex(random_bytes(8)) . '.' . $extensionImage;
                    if (!move_uploaded_file($imageUpload['tmp_name'], $dossierUploads . '/' . $nomImageTeleverse)) {
                        $erreur = "L'image n’a pas pu être enregistrée. Réessayez.";
                    } else {
                        $actu['image'] = '/assets/uploads/' . $nomImageTeleverse;
                    }
                }
                if (!$erreur && $extensionVideo !== null) {
                    $nomVideoTeleversee = 'actu-video-' . bin2hex(random_bytes(8)) . '.' . $extensionVideo;
                    if (!move_uploaded_file($videoUpload['tmp_name'], $dossierUploads . '/' . $nomVideoTeleversee)) {
                        $erreur = 'La vidéo n’a pas pu être enregistrée. Réessayez.';
                    } else {
                        $actu['video'] = '/assets/uploads/' . $nomVideoTeleversee;
                    }
                } elseif (!$erreur && $supprimerVideo) {
                    $actu['video'] = null;
                }

                if ($erreur) {
                    foreach ([$nomImageTeleverse, $nomVideoTeleversee] as $nomFichier) {
                        if ($nomFichier && is_file($dossierUploads . '/' . $nomFichier) && !unlink($dossierUploads . '/' . $nomFichier)) {
                            throw new RuntimeException('Impossible de nettoyer un fichier après l’échec du téléversement.');
                        }
                    }
                } else {
                    try {
                        $slug = slugify($actu['titre']) . ($id ? '' : '-' . substr(uniqid(), -5));
                        if ($id) {
                            $stmt = $pdo->prepare("UPDATE actualites SET titre=?, resume=?, contenu=?, image=?, video=?, categorie_id=?, statut=? WHERE id=?");
                            $stmt->execute([$actu['titre'], $actu['resume'], $actu['contenu'], $actu['image'], $actu['video'] ?? null, $actu['categorie_id'], $actu['statut'], $id]);
                        } else {
                            $stmt = $pdo->prepare("INSERT INTO actualites (titre, slug, resume, contenu, image, video, categorie_id, statut, admin_id) VALUES (?,?,?,?,?,?,?,?,?)");
                            $stmt->execute([$actu['titre'], $slug, $actu['resume'], $actu['contenu'], $actu['image'], $actu['video'] ?? null, $actu['categorie_id'], $actu['statut'], $_SESSION['admin_id']]);
                        }
                    } catch (Throwable $e) {
                        foreach ([$nomImageTeleverse, $nomVideoTeleversee] as $nomFichier) {
                            if ($nomFichier && is_file($dossierUploads . '/' . $nomFichier) && !unlink($dossierUploads . '/' . $nomFichier)) {
                                throw new RuntimeException('Impossible de nettoyer un fichier après l’échec de son enregistrement.', 0, $e);
                            }
                        }
                        throw $e;
                    }

                    foreach ([
                        $nomImageTeleverse ? ($trouve['image'] ?? null) : null,
                        ($nomVideoTeleversee || $supprimerVideo) ? ($trouve['video'] ?? null) : null,
                    ] as $ancienFichier) {
                        if (is_string($ancienFichier) && strpos($ancienFichier, '/assets/uploads/') === 0) {
                            $ancienChemin = $dossierUploads . '/' . basename($ancienFichier);
                            if (is_file($ancienChemin) && !unlink($ancienChemin)) {
                                throw new RuntimeException('L’enregistrement a réussi, mais un ancien fichier n’a pas pu être supprimé.');
                            }
                        }
                    }
                    signalerModificationPublique();
                    redirect('/admin/actualites?ok=1');
                }
            }
        }
    }
}

$page_admin = 'actualites';
$titre_admin = $id ? 'Modifier l\'actualité' : 'Nouvelle actualité';
require_once __DIR__ . '/includes/admin-header.php';
?>

<div class="admin-entete"><h1><?= $id ? "Modifier l'actualité" : 'Nouvelle actualité' ?></h1></div>

<?php if ($erreur): ?><div class="alerte alerte-erreur"><?= h($erreur) ?></div><?php endif; ?>

<div class="admin-carte">
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <div class="champ">
            <label for="titre">Titre *</label>
            <input type="text" id="titre" name="titre" required value="<?= h($actu['titre']) ?>">
        </div>
        <div class="grille grille-2">
            <div class="champ">
                <label for="categorie_id">Catégorie</label>
                <select id="categorie_id" name="categorie_id">
                    <option value="">— Aucune —</option>
                    <?php foreach ($categories as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $actu['categorie_id'] == $c['id'] ? 'selected' : '' ?>><?= h($c['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="statut">Statut</label>
                <select id="statut" name="statut">
                    <option value="publie" <?= $actu['statut'] === 'publie' ? 'selected' : '' ?>>Publié</option>
                    <option value="brouillon" <?= $actu['statut'] === 'brouillon' ? 'selected' : '' ?>>Brouillon</option>
                </select>
            </div>
        </div>
        <div class="champ">
            <label for="resume">Résumé court (affiché dans les listes)</label>
            <input type="text" id="resume" name="resume" value="<?= h($actu['resume']) ?>">
        </div>
        <div class="champ">
            <label for="contenu">Contenu *</label>
            <textarea id="contenu" name="contenu" rows="10" required><?= h($actu['contenu']) ?></textarea>
        </div>
        <div class="champ">
            <label for="image">Image</label>
            <?php if ($actu['image']): ?><img src="<?= h(siteAssetUrl($actu['image'])) ?>" style="max-width:200px; border-radius:4px; margin-bottom:10px;"><?php endif; ?>
            <input type="file" id="image" name="image" accept=".jpg,.jpeg,.png,.webp">
            <small>100 Mo maximum.</small>
        </div>
        <div class="champ">
            <label for="video">Vidéo (MP4, WebM ou OGG)</label>
            <?php if (!empty($actu['video'])): ?>
                <video controls preload="metadata" style="display:block;max-width:320px;margin-bottom:10px;"><source src="<?= h(siteAssetUrl($actu['video'])) ?>">Votre navigateur ne prend pas en charge la lecture de cette vidéo.</video>
                <label><input type="checkbox" name="supprimer_video" value="1" <?= !empty($_POST['supprimer_video']) ? 'checked' : '' ?>> Supprimer la vidéo actuelle</label>
            <?php endif; ?>
            <input type="file" id="video" name="video" accept=".mp4,.webm,.ogv,.ogg,video/mp4,video/webm,video/ogg">
            <small>100 Mo maximum. Choisir une nouvelle vidéo remplacera la vidéo actuelle.</small>
        </div>
        <button type="submit" class="bouton bouton-emeraude">Enregistrer</button>
        <a href="<?= BASE_URL ?>/admin/actualites.php" class="bouton bouton-contour" style="color:var(--emeraude-800); border-color:var(--plâtre-200);">Annuler</a>
    </form>
</div>

<?php require_once __DIR__ . '/includes/admin-footer.php'; ?>
