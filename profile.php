<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
$lang = currentLanguage();
$istAr = $lang === 'ar';

requireAuth('login.php');

$user   = currentUser();
$userId = (int) $user['id'];
$activePage = null; // Profil ist kein eigener Menüpunkt in nav-config.php

/* ------------------------------------------------------------------ *
 *  Static reference data (no new tables — matches the varchar/enum
 *  columns already defined on `user_profiles`).
 * ------------------------------------------------------------------ */

const WILAYAS = [
    '01 - Adrar', '02 - Chlef', '03 - Laghouat', '04 - Oum El Bouaghi', '05 - Batna',
    '06 - Béjaïa', '07 - Biskra', '08 - Béchar', '09 - Blida', '10 - Bouira',
    '11 - Tamanrasset', '12 - Tébessa', '13 - Tlemcen', '14 - Tiaret', '15 - Tizi Ouzou',
    '16 - Alger', '17 - Djelfa', '18 - Jijel', '19 - Sétif', '20 - Saïda',
    '21 - Skikda', '22 - Sidi Bel Abbès', '23 - Annaba', '24 - Guelma', '25 - Constantine',
    '26 - Médéa', '27 - Mostaganem', '28 - M\'Sila', '29 - Mascara', '30 - Ouargla',
    '31 - Oran', '32 - El Bayadh', '33 - Illizi', '34 - Bordj Bou Arréridj', '35 - Boumerdès',
    '36 - El Tarf', '37 - Tindouf', '38 - Tissemsilt', '39 - El Oued', '40 - Khenchela',
    '41 - Souk Ahras', '42 - Tipaza', '43 - Mila', '44 - Aïn Defla', '45 - Naâma',
    '46 - Aïn Témouchent', '47 - Ghardaïa', '48 - Relizane', '49 - Timimoun',
    '50 - Bordj Badji Mokhtar', '51 - Ouled Djellal', '52 - Béni Abbès', '53 - In Salah',
    '54 - In Guezzam', '55 - Touggourt', '56 - Djanet', '57 - El M\'Ghair', '58 - El Meniaa',
];

const TRACKS = [
    'sciences_experimentales'  => 'Sciences expérimentales',
    'mathematiques'            => 'Mathématiques',
    'techniques_mathematiques' => 'Techniques mathématiques',
    'gestion_economie'         => 'Gestion et économie',
    'lettres_philosophie'      => 'Lettres et philosophie',
    'langues_etrangeres'       => 'Langues étrangères',
    'sciences_islamiques'      => 'Sciences islamiques',
    'arts'                     => 'Arts',
];

const PREFERRED_LANGS = [
    'fr' => 'Français',
    'en' => 'English',
    'de' => 'Deutsch',
    'ar' => 'العربية',
];

/* ------------------------------------------------------------------ *
 *  Avatar upload settings — the upload directory lives under the
 *  project root (same level as this file), served like any other
 *  static asset. A .htaccess is written into it on first use to make
 *  sure nothing inside it can ever be executed as a script.
 * ------------------------------------------------------------------ */

const AVATAR_REL_DIR   = 'uploads/avatars';
const AVATAR_MAX_BYTES = 2 * 1024 * 1024; // 2 MB
const AVATAR_MIME_EXT  = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

// Server-side image processing (only used when the GD extension is
// available — see processAvatarImage() below). Keeps avatars sharp
// but small: square crop, sane max resolution, sensible compression.
const AVATAR_TARGET_SIZE   = 900;  // px, square output (width == height)
const AVATAR_JPEG_QUALITY  = 92;   // 0-100, visually near-lossless
const AVATAR_WEBP_QUALITY  = 92;   // 0-100
const AVATAR_PNG_COMPRESSION = 6;  // 0-9, PNG is lossless regardless
const AVATAR_MAX_PIXELS    = 40_000_000; // guards against decompression-bomb style uploads

function avatarDirPath(): string
{
    return __DIR__ . '/' . AVATAR_REL_DIR;
}

/**
 * Creates the upload directory (and a hardening .htaccess) on first use.
 * Never touches anything outside of uploads/avatars/.
 */
function ensureAvatarDir(): void
{
    $dir = avatarDirPath();

    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        file_put_contents(
            $htaccess,
            "# Uploaded files only — never execute scripts from this folder.\n" .
            "<IfModule mod_php7.c>\n    php_flag engine off\n</IfModule>\n" .
            "<IfModule mod_php8.c>\n    php_flag engine off\n</IfModule>\n" .
            "<FilesMatch \"\\.(php|phtml|php\\d|phar|pht|cgi|pl)$\">\n" .
            "    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n" .
            "    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n" .
            "</FilesMatch>\n"
        );
    }
}

/**
 * Reads the source image, corrects EXIF rotation (JPEG only), crops it
 * to a centered square and resizes it down to AVATAR_TARGET_SIZE, then
 * encodes it back using a sensible quality setting.
 *
 * Returns ['blob' => string, 'ext' => string] on success, or null if
 * the image could not be processed (caller must then fall back to
 * storing the original upload untouched — see handleAvatarUpload()).
 *
 * Never throws: any unexpected failure results in null so the caller
 * can safely fall back.
 */
function processAvatarImage(string $srcPath, string $mimeType): ?array
{
    if (!extension_loaded('gd')) {
        return null;
    }

    $raw = @file_get_contents($srcPath);
    if ($raw === false || $raw === '') {
        return null;
    }

    $src = @imagecreatefromstring($raw);
    if (!$src) {
        return null;
    }

    // Reject absurd pixel counts before doing any real work with them
    // (a small file can still decode into a huge canvas).
    $srcW = imagesx($src);
    $srcH = imagesy($src);
    if ($srcW <= 0 || $srcH <= 0 || ($srcW * $srcH) > AVATAR_MAX_PIXELS) {
        imagedestroy($src);
        return null;
    }

    // --- EXIF orientation correction (JPEG only) ------------------
    if ($mimeType === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($srcPath);
        $orientation = $exif['Orientation'] ?? null;

        if (is_int($orientation) || ctype_digit((string) $orientation)) {
            $orientation = (int) $orientation;

            switch ($orientation) {
                case 3: // 180°
                    $rotated = imagerotate($src, 180, 0);
                    break;
                case 6: // 90° CW
                    $rotated = imagerotate($src, -90, 0);
                    break;
                case 8: // 90° CCW
                    $rotated = imagerotate($src, 90, 0);
                    break;
                default:
                    $rotated = null;
            }

            if ($rotated) {
                imagedestroy($src);
                $src = $rotated;
                $srcW = imagesx($src);
                $srcH = imagesy($src);
            }

            // Rarer mirrored orientations.
            if (in_array($orientation, [2, 4, 5, 7], true) && function_exists('imageflip')) {
                imageflip($src, IMG_FLIP_HORIZONTAL);
            }
        }
    }

    // --- Center square crop ----------------------------------------
    $side = min($srcW, $srcH);
    $cropX = (int) (($srcW - $side) / 2);
    $cropY = (int) (($srcH - $side) / 2);

    // --- Resize down to the target avatar resolution ----------------
    $target = AVATAR_TARGET_SIZE;
    $dst = imagecreatetruecolor($target, $target);
    if (!$dst) {
        imagedestroy($src);
        return null;
    }

    // Preserve transparency for PNG/WebP sources instead of turning
    // it black/white.
    if ($mimeType === 'image/png' || $mimeType === 'image/webp') {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $target, $target, $transparent);
    }

    $ok = imagecopyresampled(
        $dst, $src,
        0, 0, $cropX, $cropY,
        $target, $target, $side, $side
    );

    imagedestroy($src);

    if (!$ok) {
        imagedestroy($dst);
        return null;
    }

    // --- Encode -------------------------------------------------
    $ext = AVATAR_MIME_EXT[$mimeType] ?? 'jpg';
    $blob = null;

    ob_start();
    switch ($mimeType) {
        case 'image/png':
            imagepng($dst, null, AVATAR_PNG_COMPRESSION);
            break;
        case 'image/webp':
            if (function_exists('imagewebp')) {
                imagewebp($dst, null, AVATAR_WEBP_QUALITY);
            } else {
                // No WebP encoder available — re-encode as JPEG instead.
                imagejpeg($dst, null, AVATAR_JPEG_QUALITY);
                $ext = 'jpg';
            }
            break;
        case 'image/jpeg':
        default:
            imagejpeg($dst, null, AVATAR_JPEG_QUALITY);
            $ext = 'jpg';
            break;
    }
    $blob = ob_get_clean();

    imagedestroy($dst);

    if ($blob === false || $blob === null || $blob === '') {
        return null;
    }

    return ['blob' => $blob, 'ext' => $ext];
}

/**
 * Validates and stores an uploaded avatar. Returns the new relative
 * URL on success, or null if there was nothing to do / it failed
 * (in which case $error is set).
 */
function handleAvatarUpload(array $file, ?string &$error): ?string
{
    global $istAr;
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // no file submitted, keep the existing avatar
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = ($istAr ? 'فشل رفع الصورة (الرمز ' : 'Bild-Upload fehlgeschlagen (Code ') . (int) $file['error'] . ').';
        return null;
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        $error = $istAr ? 'ملف غير صالح.' : 'Ungültige Datei.';
        return null;
    }

    if ($file['size'] <= 0 || $file['size'] > AVATAR_MAX_BYTES) {
        $error = $istAr ? 'يجب ألا تتجاوز الصورة 2 MB.' : 'Das Bild darf höchstens 2 MB groß sein.';
        return null;
    }

    // Trust the actual file content, never the client-supplied name/type.
    $finfo    = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
    if ($finfo) {
        finfo_close($finfo);
    }

    if ($mimeType === false || !isset(AVATAR_MIME_EXT[$mimeType])) {
        $error = $istAr ? 'صيغة الصورة غير مسموحة (jpg أو png أو webp فقط).' : 'Bildformat nicht erlaubt (nur jpg, png oder webp).';
        return null;
    }

    // Double-check it is really a decodable image (blocks disguised files).
    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        $error = $istAr ? 'الملف المرسل ليس صورة صالحة.' : 'Die gesendete Datei ist kein gültiges Bild.';
        return null;
    }

    ensureAvatarDir();

    // Try to process the image server-side (crop to square, resize,
    // fix EXIF rotation, re-encode at a sensible quality). If GD is
    // missing or processing fails for any reason, we fall back to
    // storing the validated original file untouched — never a fatal
    // error either way.
    $processed = processAvatarImage($file['tmp_name'], $mimeType);

    if ($processed !== null) {
        $ext      = $processed['ext'];
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = avatarDirPath() . '/' . $filename;

        if (@file_put_contents($destPath, $processed['blob']) === false) {
            $error = $istAr ? 'تعذّر حفظ الصورة، حاول مرة أخرى.' : 'Bild konnte nicht gespeichert werden, bitte erneut versuchen.';
            return null;
        }

        @chmod($destPath, 0644);

        return AVATAR_REL_DIR . '/' . $filename;
    }

    // Fallback: GD unavailable or processing failed — keep the
    // existing, already-validated raw-upload behaviour.
    $ext      = AVATAR_MIME_EXT[$mimeType];
    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = avatarDirPath() . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        $error = $istAr ? 'تعذّر حفظ الصورة، حاول مرة أخرى.' : 'Bild konnte nicht gespeichert werden, bitte erneut versuchen.';
        return null;
    }

    @chmod($destPath, 0644);

    return AVATAR_REL_DIR . '/' . $filename;
}

/**
 * Removes a previously stored avatar file, but only if it really is
 * one of ours (prevents any path escaping from deleting other files).
 */
function deleteOldAvatar(?string $relativeUrl): void
{
    if (!$relativeUrl) {
        return;
    }

    $expectedPrefix = AVATAR_REL_DIR . '/';
    if (!str_starts_with($relativeUrl, $expectedPrefix)) {
        return;
    }

    $filename = basename($relativeUrl);
    if ($filename === '' || $filename !== $relativeUrl && dirname($relativeUrl) !== AVATAR_REL_DIR) {
        return;
    }

    $path = avatarDirPath() . '/' . $filename;
    if (is_file($path)) {
        @unlink($path);
    }
}

/* ------------------------------------------------------------------ *
 *  Load the existing profile row (user_profiles is 1-1 with users
 *  via the UNIQUE user_id column — no schema change needed here).
 * ------------------------------------------------------------------ */

function loadProfile(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT * FROM user_profiles WHERE user_id = :user_id LIMIT 1');
    $stmt->execute(['user_id' => $userId]);
    $row = $stmt->fetch();

    return $row ?: [
        'avatar_url'     => null,
        'bio'            => null,
        'birth_date'     => null,
        'phone'          => null,
        'wilaya'         => null,
        'school_name'    => null,
        'track'          => 'langues_etrangeres',
        'preferred_lang' => 'fr',
    ];
}

$pdo     = db();
$profile = loadProfile($pdo, $userId);

/* Punkte getrennt nach 3AS und 2AS (Tabelle exercise_results, Spalte bereich).
   $pointsSummary bleibt die Gesamtzahl für Erfolge und alte Anzeigen. */
require_once __DIR__ . '/points.php';
$pointsSummary  = getUserPointsSummary($pdo, $userId);
$pointsByBereich = getUserPointsByBereich($pdo, $userId);

/* Themen-Titel aus lehrplan-config.php (einzige Quelle für Thema-Keys). */
$themaTitles = [];
try {
    $lehrplanCfg = require __DIR__ . '/lehrplan-config.php';
    foreach (($lehrplanCfg['teile'] ?? []) as $teilCfg) {
        foreach (($teilCfg['themen'] ?? []) as $themaCfg) {
            $themaTitles[(string) $themaCfg['key']] = (string) ($themaCfg['title'] ?? $themaCfg['key']);
        }
    }
} catch (Throwable $e) {
    $themaTitles = [];
}

$errors  = [];
$success = false;

/* Form state, pre-filled from the current profile row. */
$form = [
    'bio'            => (string) ($profile['bio'] ?? ''),
    'birth_date'     => (string) ($profile['birth_date'] ?? ''),
    'phone'          => (string) ($profile['phone'] ?? ''),
    'wilaya'         => (string) ($profile['wilaya'] ?? ''),
    'school_name'    => (string) ($profile['school_name'] ?? ''),
    'track'          => (string) ($profile['track'] ?? 'langues_etrangeres'),
    'preferred_lang' => (string) ($profile['preferred_lang'] ?? 'fr'),
];
$currentAvatarUrl = $profile['avatar_url'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $errors[] = $istAr ? 'انتهت الجلسة، حاول مرة أخرى.' : 'Sitzung abgelaufen, bitte erneut versuchen.';
    } else {
        // ---- collect + normalize -------------------------------------------------
        $form['bio']            = trim((string) ($_POST['bio'] ?? ''));
        $form['birth_date']     = trim((string) ($_POST['birth_date'] ?? ''));
        $form['phone']          = trim((string) ($_POST['phone'] ?? ''));
        $form['wilaya']         = trim((string) ($_POST['wilaya'] ?? ''));
        $form['school_name']    = trim((string) ($_POST['school_name'] ?? ''));
        $form['track']          = trim((string) ($_POST['track'] ?? ''));
        $form['preferred_lang'] = trim((string) ($_POST['preferred_lang'] ?? ''));

        // ---- server-side validation ------------------------------------------------
        $bio = strip_tags($form['bio']);
        if (mb_strlen($bio) > 1000) {
            $errors[] = $istAr ? 'يجب ألا يتجاوز النص عنك 1000 حرف.' : '„Über mich“ darf höchstens 1000 Zeichen haben.';
        }

        $birthDate = null;
        if ($form['birth_date'] !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $form['birth_date']);
            $today = new DateTime('today');
            if (!$d || $d->format('Y-m-d') !== $form['birth_date']) {
                $errors[] = $istAr ? 'تاريخ الميلاد غير صالح.' : 'Ungültiges Geburtsdatum.';
            } elseif ($d > $today) {
                $errors[] = $istAr ? 'لا يمكن أن يكون تاريخ الميلاد في المستقبل.' : 'Das Geburtsdatum darf nicht in der Zukunft liegen.';
            } elseif ((int) $d->format('Y') < 1930) {
                $errors[] = $istAr ? 'تاريخ الميلاد غير صالح.' : 'Ungültiges Geburtsdatum.';
            } else {
                $birthDate = $form['birth_date'];
            }
        }

        $phone = null;
        if ($form['phone'] !== '') {
            if (mb_strlen($form['phone']) > 30 || !preg_match('/^[0-9+\-\s]{6,30}$/', $form['phone'])) {
                $errors[] = $istAr ? 'رقم الهاتف غير صالح.' : 'Ungültige Telefonnummer.';
            } else {
                $phone = $form['phone'];
            }
        }

        $wilaya = null;
        if ($form['wilaya'] !== '') {
            if (!in_array($form['wilaya'], WILAYAS, true)) {
                $errors[] = $istAr ? 'الولاية غير صالحة.' : 'Ungültige Wilaya.';
            } else {
                $wilaya = $form['wilaya'];
            }
        }

        $schoolName = null;
        if ($form['school_name'] !== '') {
            $schoolName = strip_tags($form['school_name']);
            if (mb_strlen($schoolName) > 190) {
                $errors[] = $istAr ? 'اسم الثانوية طويل جدًا (190 حرفًا كحد أقصى).' : 'Der Schulname ist zu lang (höchstens 190 Zeichen).';
            }
        }

        $track = $form['track'];
        if (!array_key_exists($track, TRACKS)) {
            $errors[] = $istAr ? 'الشعبة غير صالحة.' : 'Ungültige Fachrichtung.';
        }

        $preferredLang = $form['preferred_lang'];
        if (!array_key_exists($preferredLang, PREFERRED_LANGS)) {
            $errors[] = $istAr ? 'اللغة المفضلة غير صالحة.' : 'Ungültige Lieblingssprache.';
        }

        // ---- avatar upload (optional) ----------------------------------------------
        $avatarError = null;
        $newAvatarUrl = null;
        if (!empty($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $newAvatarUrl = handleAvatarUpload($_FILES['avatar'], $avatarError);
            if ($avatarError !== null) {
                $errors[] = $avatarError;
            }
        }

        // ---- persist -----------------------------------------------------------------
        if (!$errors) {
            $finalAvatarUrl = $newAvatarUrl ?? $currentAvatarUrl;

            $stmt = $pdo->prepare(
                'INSERT INTO user_profiles
                    (user_id, avatar_url, bio, birth_date, phone, wilaya, school_name, track, preferred_lang)
                 VALUES
                    (:user_id, :avatar_url, :bio, :birth_date, :phone, :wilaya, :school_name, :track, :preferred_lang)
                 ON DUPLICATE KEY UPDATE
                    avatar_url     = VALUES(avatar_url),
                    bio            = VALUES(bio),
                    birth_date     = VALUES(birth_date),
                    phone          = VALUES(phone),
                    wilaya         = VALUES(wilaya),
                    school_name    = VALUES(school_name),
                    track          = VALUES(track),
                    preferred_lang = VALUES(preferred_lang)'
            );

            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':avatar_url', $finalAvatarUrl, $finalAvatarUrl === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':bio', $bio !== '' ? $bio : null, $bio !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':birth_date', $birthDate, $birthDate === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':phone', $phone, $phone === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':wilaya', $wilaya, $wilaya === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':school_name', $schoolName, $schoolName === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':track', $track, PDO::PARAM_STR);
            $stmt->bindValue(':preferred_lang', $preferredLang, PDO::PARAM_STR);
            $stmt->execute();

            // Only remove the old file once the new one is safely referenced in DB.
            if ($newAvatarUrl !== null && $currentAvatarUrl !== null && $currentAvatarUrl !== $newAvatarUrl) {
                deleteOldAvatar($currentAvatarUrl);
            }

            // Erfolgreich gespeichert - zurück zur Plattform (index.php), statt auf
            // profile.php stehen zu bleiben. Gilt gleichermaßen für die erste
            // Profil-Vervollständigung direkt nach der Registrierung wie für
            // spätere Bearbeitungen. Kurzer Erfolgshinweis via Query-Parameter,
            // kein neues Session-Flash-System nötig.
            header('Location: index.php?profile_saved=1');
            exit;
        } elseif ($newAvatarUrl !== null) {
            // Validation failed elsewhere but a file was already written to disk — clean it up.
            deleteOldAvatar($newAvatarUrl);
        }
    }
}

/* Kurs-Status und Rang für die Profil-Kopfzeile (2026-12-14). */
require_once __DIR__ . '/config/zugang.php';
$hatBac = hatAktivenKauf($user, 'bac');
$hat2as = hatAktivenKauf($user, '2as');
/* Rang getrennt pro Bereich (3AS-Rangliste und 2AS-Rangliste). */
$rangByBereich = [
    '3as' => punkteRangImBereich($pdo, $userId, '3as'),
    '2as' => punkteRangImBereich($pdo, $userId, '2as'),
];
$rang = $rangByBereich['3as'];

/* Level-System und Erfolge (2026-12-14): aus echten Punkten berechnet. */
$punkteGesamt = (int) $pointsSummary['total'];
$T = $istAr ? [
    'profil' => 'الملف الشخصي', 'level' => 'المستوى',
    'platzListe' => 'المركز %d في قائمة الأوائل',
    'platzBereich' => 'المركز %d في قائمة %s', 'punkte3as' => 'نقاط 3AS (البكالوريا)', 'punkte2as' => 'نقاط 2AS (السنة الثانية)',
    'level3as' => 'مستوى 3AS', 'level2as' => 'مستوى 2AS', 'keinePunkteBereich' => 'لا نقاط في %s بعد.',
    'nochPunkte' => 'تبقّى <b>%d نقطة</b> للوصول إلى مستوى «%s» (%d %% تمّ).',
    'hoechstes' => 'وصلت إلى أعلى مستوى — أنت بطل الباكالوريا.',
    'punkteGesamt' => 'مجموع النقاط', 'vonGeuebten' => 'من %d في الدروس المُتمرَّن عليها',
    'lektionenGeuebt' => 'دروس قمت بتمارينها', 'deinPlatz' => 'مركزك في التحدي',
    'erfolgeOffen' => 'إنجازات مفتوحة',
    'meinePunkte' => 'نقاطي',
    'punkteText' => 'أفضل نتيجة في كل درس هي التي تُحسب. أول ضغطة على «تصحيح التمارين» في كل زيارة فقط تعطي النقاط.',
    'lektion' => 'الدرس', 'punkte' => 'نقطة', 'zurListe' => 'إلى قائمة الأوائل',
    'keinePunkte' => 'لا نقاط بعد. قم بتمرين واضغط على «تصحيح التمارين» وستظهر نقاطك هنا.',
    'lektionenOeffnen' => 'فتح الدروس',
    'meineErfolge' => 'إنجازاتي', 'erfolgeText' => '%d من %d مفتوحة. اجمع النقاط وافتحها كلها.',
    'meineKurse' => 'دوراتي', 'kurseText' => 'وصولك إلى الدورات.',
    'bacTitel' => 'الباكالوريا (3AS) — 53 درسًا', 'asTitel' => 'السنة الثانية (2AS) — 26 وحدة',
    'frei' => '✓ مفتوحة', 'videoGratis' => 'الفيديو 1 مجانًا',
    'bacOffen' => 'كل الدروس والفيديوهات والتمارين مفتوحة لك.',
    'bacZu' => 'بدون شراء ترى من كل درس الفيديو 1 فقط. مع الدورة تفتح كل شيء.',
    'asOffen' => 'كل الوحدات والفيديوهات والتمارين مفتوحة لك.',
    'asZu' => 'بدون شراء ترى من كل وحدة الفيديو 1 فقط. مع الدورة تفتح كل شيء.',
    'weiter' => 'متابعة التعلم', 'kaufen' => 'شراء الدورة',
    'terminTitel' => 'موعد مع الأستاذ', 'buchbar' => '✓ قابل للحجز', 'nurKaeufer' => 'للمشترين فقط',
    'terminText' => 'احجز موعدًا فرديًا واطرح أسئلتك مباشرة.', 'terminBuchen' => 'حجز موعد',
    'meineDaten' => 'بياناتي', 'datenText' => 'هنا يمكنك تغيير صورتك ومعلوماتك.',
    'bildAendern' => 'تغيير الصورة', 'bildHint' => 'JPG أو PNG أو WEBP — صور الهاتف الكبيرة تُصغَّر تلقائيًا.',
    'name' => 'الاسم', 'email' => 'البريد الإلكتروني', 'geburt' => 'تاريخ الميلاد',
    'telefon' => 'الهاتف', 'wilaya' => 'الولاية', 'waehlen' => '— اختر —',
    'richtung' => 'الشعبة', 'schule' => 'الثانوية', 'sprache' => 'اللغة المفضلة',
    'ueberMich' => 'عنّي', 'ueberMichPh' => 'بضع جمل عنك …', 'speichern' => 'حفظ التغييرات',
    'gespeichert' => 'تم حفظ الملف الشخصي.', 'schueler' => 'تلميذ(ة) في Deutsch Bac', 'ueberMichKarte' => 'نبذة عني', 'keineBio' => 'لم تكتب شيئًا عنك بعد. اكتب بضع جمل في الأسفل في «بياناتي».',
] : [
    'profil' => 'Mein Profil', 'level' => 'Level',
    'platzListe' => 'Platz %d in der Bestenliste',
    'platzBereich' => 'Platz %d in der %s-Bestenliste', 'punkte3as' => 'Punkte 3AS (Bac)', 'punkte2as' => 'Punkte 2AS',
    'level3as' => 'Level 3AS', 'level2as' => 'Level 2AS', 'keinePunkteBereich' => 'Noch keine Punkte in %s.',
    'nochPunkte' => 'Noch <b>%d Punkte</b> bis zum Level „%s“ (%d %% geschafft).',
    'hoechstes' => 'Höchstes Level erreicht — du bist ein Bac-Champion.',
    'punkteGesamt' => 'Punkte gesamt', 'vonGeuebten' => 'von %d in geübten Lektionen',
    'lektionenGeuebt' => 'Lektionen mit Übungen gemacht', 'deinPlatz' => 'Dein Platz in der Herausforderung',
    'erfolgeOffen' => 'Erfolge freigeschaltet',
    'meinePunkte' => 'Meine Punkte',
    'punkteText' => 'Dein bestes Ergebnis pro Lektion zählt. Nur das erste „Übungen überprüfen“ pro Besuch gibt Punkte.',
    'lektion' => 'Lektion', 'punkte' => 'Punkte', 'zurListe' => 'Zur Bestenliste',
    'keinePunkte' => 'Noch keine Punkte. Mache eine Übung und klicke auf „Übungen überprüfen“, dann erscheinen deine Punkte hier.',
    'lektionenOeffnen' => 'Lektionen öffnen',
    'meineErfolge' => 'Meine Erfolge', 'erfolgeText' => '%d von %d freigeschaltet. Sammle Punkte und schalte alle frei.',
    'meineKurse' => 'Meine Kurse', 'kurseText' => 'Dein Zugang zu den Kursen.',
    'bacTitel' => 'BAC (3AS) — 53 Lektionen', 'asTitel' => '2AS — 26 Einheiten',
    'frei' => '✓ Freigeschaltet', 'videoGratis' => 'Video 1 gratis',
    'bacOffen' => 'Alle Lektionen, Videos und Übungen sind für dich offen.',
    'bacZu' => 'Ohne Kauf siehst du von jeder Lektion nur Video 1. Mit dem Kurs öffnest du alles.',
    'asOffen' => 'Alle Einheiten, Videos und Übungen sind für dich offen.',
    'asZu' => 'Ohne Kauf siehst du von jeder Einheit nur Video 1. Mit dem Kurs öffnest du alles.',
    'weiter' => 'Weiter lernen', 'kaufen' => 'Kurs kaufen',
    'terminTitel' => 'Termin mit dem Lehrer', 'buchbar' => '✓ Buchbar', 'nurKaeufer' => 'Nur für Käufer',
    'terminText' => 'Buche einen 1:1-Termin und stelle deine Fragen direkt.', 'terminBuchen' => 'Termin buchen',
    'meineDaten' => 'Meine Daten', 'datenText' => 'Hier kannst du dein Profilbild und deine Angaben ändern.',
    'bildAendern' => 'Profilbild ändern', 'bildHint' => 'JPG, PNG oder WEBP — große Handy-Fotos werden automatisch verkleinert.',
    'name' => 'Name', 'email' => 'E-Mail', 'geburt' => 'Geburtsdatum',
    'telefon' => 'Telefon', 'wilaya' => 'Wilaya', 'waehlen' => '— Wählen —',
    'richtung' => 'Fachrichtung (Filière)', 'schule' => 'Schule', 'sprache' => 'Lieblingssprache',
    'ueberMich' => 'Über mich', 'ueberMichPh' => 'Ein paar Sätze über dich …', 'speichern' => 'Änderungen speichern',
    'gespeichert' => 'Profil wurde gespeichert.', 'schueler' => 'Schüler/in bei Deutsch Bac', 'ueberMichKarte' => 'Über mich', 'keineBio' => 'Du hast noch nichts über dich geschrieben. Schreibe unten bei „Meine Daten“ ein paar Sätze.',
];
$levelStufen = [
    ['name' => $istAr ? 'مبتدئ' : 'Anfänger',          'ab' => 0],
    ['name' => $istAr ? 'برونزي' : 'Bronze',           'ab' => 50],
    ['name' => $istAr ? 'فضي' : 'Silber',              'ab' => 150],
    ['name' => $istAr ? 'ذهبي' : 'Gold',               'ab' => 300],
    ['name' => $istAr ? 'بلاتيني' : 'Platin',          'ab' => 600],
    ['name' => $istAr ? 'خبير' : 'Meister',            'ab' => 1000],
    ['name' => $istAr ? 'بطل الباكالوريا' : 'Bac-Champion', 'ab' => 1500],
];
/* Level getrennt pro Bereich: 3AS-Punkte geben das 3AS-Level, 2AS-Punkte das 2AS-Level. */
$levelInfo = [];
foreach (['3as', '2as'] as $bKey) {
    $bPunkte = (int) $pointsByBereich[$bKey]['total'];
    $bIndex = 0;
    foreach ($levelStufen as $i => $stufe) {
        if ($bPunkte >= $stufe['ab']) { $bIndex = $i; }
    }
    $bNaechstes = $levelStufen[$bIndex + 1] ?? null;
    $bFortschritt = 100;
    $bBis = 0;
    if ($bNaechstes !== null) {
        $von = $levelStufen[$bIndex]['ab'];
        $bis = $bNaechstes['ab'];
        $bFortschritt = max(0, min(100, (int) round(($bPunkte - $von) / max(1, $bis - $von) * 100)));
        $bBis = max(0, $bis - $bPunkte);
    }
    $levelInfo[$bKey] = [
        'name' => $levelStufen[$bIndex]['name'],
        'naechstes' => $bNaechstes,
        'fortschritt' => $bFortschritt,
        'bisLevel' => $bBis,
        'punkte' => $bPunkte,
    ];
}
$levelName = $levelInfo['3as']['name'];
$naechstesLevel = $levelInfo['3as']['naechstes'];
$levelFortschritt = $levelInfo['3as']['fortschritt'];
$punkteBisLevel = $levelInfo['3as']['bisLevel'];
$besteProzent = 0;
foreach ($pointsSummary['items'] as $item) {
    if ($item['max'] > 0) { $besteProzent = max($besteProzent, (int) round($item['best'] / $item['max'] * 100)); }
}
$erfolge = [
    ['titel' => $istAr ? 'الخطوات الأولى' : 'Erste Schritte', 'text' => $istAr ? 'أول تمرين قمت به' : 'Erste Übung gemacht',        'ok' => $pointsSummary['lessons'] >= 1],
    ['titel' => $istAr ? 'مجتهد' : 'Fleißig',               'text' => $istAr ? 'تمرّنت على 5 دروس' : '5 Lektionen geübt',          'ok' => $pointsSummary['lessons'] >= 5],
    ['titel' => $istAr ? 'منطلق' : 'Durchstarter',          'text' => $istAr ? 'تمرّنت على 15 درسًا' : '15 Lektionen geübt',         'ok' => $pointsSummary['lessons'] >= 15],
    ['titel' => $istAr ? '100 نقطة' : '100 Punkte',         'text' => $istAr ? 'جمعت 100 نقطة' : '100 Punkte gesammelt',       'ok' => $punkteGesamt >= 100],
    ['titel' => $istAr ? '500 نقطة' : '500 Punkte',         'text' => $istAr ? 'جمعت 500 نقطة' : '500 Punkte gesammelt',       'ok' => $punkteGesamt >= 500],
    ['titel' => $istAr ? 'مثالي' : 'Perfekt',               'text' => $istAr ? 'درس بنسبة 100 %%' : 'Eine Lektion mit 100 %',     'ok' => $besteProzent >= 100],
    ['titel' => $istAr ? 'الأوائل 10' : 'Top 10',           'text' => $istAr ? 'المركز 10 أو أفضل' : 'Platz 10 oder besser',       'ok' => ($rangByBereich['3as'] !== null && $rangByBereich['3as'] <= 10) || ($rangByBereich['2as'] !== null && $rangByBereich['2as'] <= 10)],
    ['titel' => $istAr ? 'عضو الدورة' : 'Kursmitglied',     'text' => $istAr ? 'فتحت دورة' : 'Einen Kurs freigeschaltet',  'ok' => $hatBac || $hat2as],
];
$erfolgeOffen = count(array_filter($erfolge, static fn ($x) => $x['ok']));

$trackLabels = $istAr ? [
    'sciences_experimentales'  => 'علوم تجريبية',
    'mathematiques'            => 'رياضيات',
    'techniques_mathematiques' => 'تقني رياضي',
    'gestion_economie'         => 'تسيير واقتصاد',
    'lettres_philosophie'      => 'آداب وفلسفة',
    'langues_etrangeres'       => 'لغات أجنبية',
    'sciences_islamiques'      => 'علوم إسلامية',
    'arts'                     => 'فنون',
] : TRACKS;
$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$avatarDisplayUrl = $currentAvatarUrl ? $e($currentAvatarUrl) : null;
$initial = mb_strtoupper(mb_substr((string) $user['name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="<?= $istAr ? 'ar' : 'de' ?>" dir="<?= $istAr ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $e($T['profil']) ?> — Deutsch Bac</title>
<style>
:root{
  --li:#0A66C2; --li-dark:#004182; --ink:rgba(0,0,0,.9); --soft:rgba(0,0,0,.6);
  --line:#E8E8E8; --bg:#F4F2EE; --white:#fff; --gold:#B7791F; --gold-bg:#FEF6E0;
  --green:#057642; --green-bg:#E6F4EA;
}
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:-apple-system,'Segoe UI','IBM Plex Sans',Arial,sans-serif;
  background:var(--bg); color:var(--ink); min-height:100vh; font-size:15px; }
.wrap{ max-width:880px; margin:0 auto; padding:24px 16px 52px; }
.card{ background:var(--white); border-radius:12px; margin-bottom:14px;
  box-shadow:0 0 0 1px rgba(0,0,0,.08),0 4px 12px rgba(0,0,0,.05); }
.card-in{ padding:22px 26px; }
.card h2{ font-size:20px; font-weight:600; margin-bottom:4px; }
.card .sub{ color:var(--soft); font-size:14px; margin-bottom:16px; }

/* Profilkopf wie LinkedIn: Banner + überlappendes Bild */
.banner{ height:170px; border-radius:12px 12px 0 0;
  background:linear-gradient(115deg,#0A66C2 0%,#378FE9 55%,#70B5F9 100%); }
.kopf{ padding:0 26px 22px; }
.kopf-bild{ margin-top:-76px; width:152px; height:152px; border-radius:50%;
  border:4px solid #fff; object-fit:cover; background:#EAF3FC; color:var(--li-dark);
  display:flex; align-items:center; justify-content:center; font-size:62px; font-weight:700; }
.kopf .name{ font-size:28px; font-weight:600; margin-top:12px; line-height:1.2; }
.headline{ font-size:16.5px; margin-top:5px; }
.ort{ color:var(--soft); font-size:14.5px; margin-top:6px; }
.ort b{ color:var(--li); font-weight:600; }
.aktionen{ display:flex; gap:10px; flex-wrap:wrap; margin-top:16px; }
.btn-li{ display:inline-block; background:var(--li); color:#fff; font-weight:600;
  padding:8px 20px; border-radius:999px; text-decoration:none; font-size:15px; border:1px solid var(--li); }
.btn-li:hover{ background:var(--li-dark); }
.btn-li-zweit{ background:#fff; color:var(--li); }
.btn-li-zweit:hover{ background:#EBF4FC; box-shadow:inset 0 0 0 1px var(--li); }

/* Level-Zeile im Kopf */
.level-box{ margin-top:18px; background:#F8FAFD; border:1px solid #E3EDF7;
  border-radius:10px; padding:14px 18px; }
.level-kopf{ display:flex; justify-content:space-between; gap:12px; font-size:14.5px; flex-wrap:wrap; }
.level-kopf b{ color:var(--li-dark); }
.level-bar{ height:8px; border-radius:999px; background:#E3EDF7; overflow:hidden; margin-top:10px; }
.level-bar > span{ display:block; height:100%; border-radius:999px; background:var(--li); }

/* Statistik wie LinkedIn-Zahlen */
.zahlen{ display:grid; grid-template-columns:repeat(4,1fr); text-align:center; }
.zahl{ padding:16px 8px; }
.zahl + .zahl{ border-inline-start:1px solid var(--line); }
.zahl .num{ font-size:26px; font-weight:700; color:var(--li-dark); }
.zahl .lbl{ font-size:13px; color:var(--soft); margin-top:4px; line-height:1.35; }

.bio-text{ line-height:1.65; }
.bio-leer{ color:var(--soft); }

.points-list{ display:flex; flex-direction:column; gap:15px; }
.points-row .top{ display:flex; justify-content:space-between; gap:12px; font-size:14.5px; margin-bottom:6px; }
.points-row .t{ font-weight:600; }
.points-row .s{ color:var(--soft); white-space:nowrap; }
.points-bar{ height:8px; border-radius:999px; background:#EAF0F6; overflow:hidden; }
.points-bar > span{ display:block; height:100%; border-radius:999px; background:var(--li); }

/* Erfolge wie LinkedIn-Bescheinigungen */
.erfolg{ display:flex; gap:16px; padding:14px 0; }
.erfolg + .erfolg{ border-top:1px solid var(--line); }
.erfolg .logo{ width:52px; height:52px; border-radius:6px; flex-shrink:0;
  display:flex; align-items:center; justify-content:center; font-size:22px; font-weight:700;
  background:#F3F3F3; color:#B6B6B6; }
.erfolg.ok .logo{ background:var(--gold-bg); color:var(--gold); }
.erfolg .t{ font-weight:600; font-size:16px; }
.erfolg .x{ color:var(--soft); font-size:14px; margin-top:2px; }

/* Kurse wie Berufserfahrung */
.kurs{ display:flex; gap:16px; padding:16px 0; }
.kurs + .kurs{ border-top:1px solid var(--line); }
.kurs .logo{ width:56px; height:56px; border-radius:6px; flex-shrink:0; color:#fff;
  display:flex; align-items:center; justify-content:center; font-weight:700; font-size:15px; }
.logo-bac{ background:var(--li); } .logo-2as{ background:#057642; } .logo-termin{ background:#7C3AED; }
.kurs-mitte{ flex:1; min-width:0; }
.kurs-titel{ font-weight:600; font-size:16.5px; }
.kurs-status{ font-size:14px; margin-top:2px; }
.kurs-status.ok{ color:var(--green); font-weight:600; }
.kurs-status.frei{ color:var(--soft); }
.kurs-text{ color:var(--soft); font-size:14.5px; margin-top:6px; line-height:1.55; }
.kurs .btn-li{ margin-top:12px; padding:6px 18px; font-size:14.5px; }

/* Formular */
.avatar-row{ display:flex; align-items:center; gap:18px; margin-bottom:22px; }
.avatar{ width:76px; height:76px; border-radius:50%; object-fit:cover; flex-shrink:0;
  background:#EAF3FC; color:var(--li-dark);
  display:flex; align-items:center; justify-content:center; font-size:28px; font-weight:700; }
.file-btn{ display:inline-block; padding:8px 18px; border:1px solid var(--li); border-radius:999px;
  font-size:14.5px; font-weight:600; cursor:pointer; color:var(--li); background:#fff; }
.file-btn:hover{ background:#EBF4FC; }
.hint{ display:block; color:var(--soft); font-size:12.5px; margin-top:6px; }
.grid-2{ display:grid; grid-template-columns:1fr 1fr; gap:16px; }
.field{ margin-bottom:16px; }
label{ display:block; font-size:13.5px; font-weight:600; margin-bottom:6px; }
input[type="text"], input[type="tel"], input[type="date"], select, textarea{
  width:100%; padding:11px 13px; border:1px solid #B9B9B9; border-radius:6px;
  font-family:inherit; font-size:15px; background:#fff; color:var(--ink); }
input:disabled{ background:#F3F3F3; color:var(--soft); }
textarea{ resize:vertical; min-height:90px; }
input:focus, select:focus, textarea:focus{ outline:2px solid var(--li); outline-offset:-1px; border-color:var(--li); }
.btn{ width:100%; padding:13px 22px; border:none; border-radius:999px; background:var(--li);
  color:#fff; font-weight:600; font-size:16px; cursor:pointer; margin-top:6px; }
.btn:hover{ background:var(--li-dark); }
.errors{ background:#FDECEA; border:1px solid #F5C6C0; color:#B3261E;
  border-radius:8px; padding:14px 16px; font-size:14px; margin-bottom:18px; }
.errors ul{ padding-inline-start:18px; }
.success{ background:var(--green-bg); border:1px solid #A8DAB5; color:var(--green);
  border-radius:8px; padding:14px 16px; font-size:14px; margin-bottom:18px; }
@media (max-width:640px){ .zahlen{ grid-template-columns:1fr 1fr; }
  .zahl:nth-child(3){ border-inline-start:none; }
  .grid-2{ grid-template-columns:1fr; } .banner{ height:120px; }
  .kopf-bild{ width:118px; height:118px; margin-top:-59px; font-size:48px; } }
</style>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>
  <div class="wrap">

    <!-- Profilkopf wie LinkedIn -->
    <section class="card">
      <div class="banner"></div>
      <div class="kopf">
        <?php if ($avatarDisplayUrl): ?>
          <img class="kopf-bild" src="<?= $avatarDisplayUrl ?>?v=<?= time() ?>" alt="">
        <?php else: ?>
          <div class="kopf-bild"><?= $e($initial) ?></div>
        <?php endif; ?>
        <div class="name"><?= $e((string) $user['name']) ?></div>
        <div class="headline"><?= $e($T['schueler']) ?> · <?= $e($T['level3as']) ?>: <?= $e($levelInfo['3as']['name']) ?> · <?= $e($T['level2as']) ?>: <?= $e($levelInfo['2as']['name']) ?><?php if (!empty($form['track']) && isset(TRACKS[$form['track']])): ?> · <?= $e(TRACKS[$form['track']]) ?><?php endif; ?></div>
        <div class="ort">
          <?php if ($form['wilaya'] !== ''): ?><?= $e($form['wilaya']) ?><?php endif; ?>
          <?php if ($form['school_name'] !== ''): ?> · <?= $e($form['school_name']) ?><?php endif; ?>
          <?php foreach (['3as' => '3AS', '2as' => '2AS'] as $bKey => $bLabel): ?><?php if ($rangByBereich[$bKey] !== null): ?> · <b><?= $e(sprintf($T['platzBereich'], (int) $rangByBereich[$bKey], $bLabel)) ?></b><?php endif; ?><?php endforeach; ?>
        </div>
        <div class="aktionen">
          <a class="btn-li" href="bac-erklaerung.php"><?= $e($T['weiter']) ?></a>
          <a class="btn-li btn-li-zweit" href="termine.php"><?= $e($T['terminBuchen']) ?></a>
          <a class="btn-li btn-li-zweit" href="herausforderungen.php"><?= $e($T['zurListe']) ?></a>
        </div>
        <div class="level-box">
          <?php foreach (['3as' => $T['level3as'], '2as' => $T['level2as']] as $bKey => $bLabel): $li = $levelInfo[$bKey]; ?>
          <div class="level-kopf"<?= $bKey === '2as' ? ' style="margin-top:14px"' : '' ?>>
            <span><b><?= $e($bLabel) ?>: <?= $e($li['name']) ?></b> (★ <?= (int) $li['punkte'] ?>)</span>
            <span>
              <?php if ($li['naechstes'] !== null): ?>
                <?= sprintf($T['nochPunkte'], (int) $li['bisLevel'], $e($li['naechstes']['name']), (int) $li['fortschritt']) ?>
              <?php else: ?>
                <?= $e($T['hoechstes']) ?>
              <?php endif; ?>
            </span>
          </div>
          <div class="level-bar"><span style="width:<?= (int) $li['fortschritt'] ?>%"></span></div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- Zahlen -->
    <section class="card"><div class="zahlen">
      <div class="zahl"><div class="num">★ <?= (int) $pointsByBereich['3as']['total'] ?></div>
        <div class="lbl"><?= $e($T['punkte3as']) ?><?php if ($pointsByBereich['3as']['max'] > 0): ?> <?= $e(sprintf($T['vonGeuebten'], (int) $pointsByBereich['3as']['max'])) ?><?php endif; ?><?php if ($rangByBereich['3as'] !== null): ?><br><?= $e(sprintf($T['platzBereich'], (int) $rangByBereich['3as'], '3AS')) ?><?php endif; ?></div></div>
      <div class="zahl"><div class="num">★ <?= (int) $pointsByBereich['2as']['total'] ?></div>
        <div class="lbl"><?= $e($T['punkte2as']) ?><?php if ($pointsByBereich['2as']['max'] > 0): ?> <?= $e(sprintf($T['vonGeuebten'], (int) $pointsByBereich['2as']['max'])) ?><?php endif; ?><?php if ($rangByBereich['2as'] !== null): ?><br><?= $e(sprintf($T['platzBereich'], (int) $rangByBereich['2as'], '2AS')) ?><?php endif; ?></div></div>
      <div class="zahl"><div class="num"><?= (int) $pointsSummary['lessons'] ?></div>
        <div class="lbl"><?= $e($T['lektionenGeuebt']) ?></div></div>
      <div class="zahl"><div class="num"><?= (int) $erfolgeOffen ?> / <?= count($erfolge) ?></div>
        <div class="lbl"><?= $e($T['erfolgeOffen']) ?></div></div>
    </div></section>

    <!-- Über mich -->
    <section class="card"><div class="card-in">
      <h2><?= $e($T['ueberMichKarte']) ?></h2>
      <?php if (trim($form['bio']) !== ''): ?>
        <p class="bio-text"><?= nl2br($e($form['bio'])) ?></p>
      <?php else: ?>
        <p class="bio-leer"><?= $e($T['keineBio']) ?></p>
      <?php endif; ?>
    </div></section>

    <!-- Punkte -->
    <section class="card" id="points"><div class="card-in">
      <h2><?= $e($T['meinePunkte']) ?></h2>
      <p class="sub"><?= $e($T['punkteText']) ?></p>
      <?php foreach (['3as' => $T['punkte3as'], '2as' => $T['punkte2as']] as $bKey => $bLabel): $bSummary = $pointsByBereich[$bKey]; ?>
        <h3 style="margin:18px 0 4px;font-size:16px"><?= $e($bLabel) ?>: ★ <?= (int) $bSummary['total'] ?><?php if ($rangByBereich[$bKey] !== null): ?> · <?= $e(sprintf($T['platzBereich'], (int) $rangByBereich[$bKey], strtoupper($bKey))) ?><?php endif; ?> · <a href="herausforderungen.php?bereich=<?= $bKey ?>"><?= $e($T['zurListe']) ?></a></h3>
        <?php if ($bSummary['items']): ?>
          <div class="points-list">
            <?php foreach ($bSummary['items'] as $item): ?>
              <?php $pct = $item['max'] > 0 ? (int) round($item['best'] / $item['max'] * 100) : 0; ?>
              <div class="points-row">
                <div class="top">
                  <span class="t"><?= $e($T['lektion']) ?> <?= (int) $item['lektion'] ?><?php if ($bKey === '3as' && !$istAr && isset($themaTitles[$item['thema']])): ?> — <?= $e($themaTitles[$item['thema']]) ?><?php endif; ?></span>
                  <span class="s"><?= (int) $item['best'] ?> / <?= (int) $item['max'] ?> <?= $e($T['punkte']) ?> · <?= $pct ?> %</span>
                </div>
                <div class="points-bar"><span style="width:<?= $pct ?>%"></span></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <p class="bio-leer"><?= $e(sprintf($T['keinePunkteBereich'], strtoupper($bKey))) ?></p>
        <?php endif; ?>
      <?php endforeach; ?>
    </div></section>

    <!-- Erfolge -->
    <section class="card"><div class="card-in">
      <h2><?= $e($T['meineErfolge']) ?></h2>
      <p class="sub"><?= $e(sprintf($T['erfolgeText'], (int) $erfolgeOffen, count($erfolge))) ?></p>
      <?php foreach ($erfolge as $erfolg): ?>
        <div class="erfolg<?= $erfolg['ok'] ? ' ok' : '' ?>">
          <div class="logo"><?= $erfolg['ok'] ? '★' : '?' ?></div>
          <div>
            <div class="t"><?= $e($erfolg['titel']) ?></div>
            <div class="x"><?= $e($erfolg['text']) ?> · Deutsch Bac</div>
          </div>
        </div>
      <?php endforeach; ?>
    </div></section>

    <!-- Kurse wie Berufserfahrung -->
    <section class="card"><div class="card-in">
      <h2><?= $e($T['meineKurse']) ?></h2>
      <p class="sub"><?= $e($T['kurseText']) ?></p>

      <div class="kurs">
        <div class="logo logo-bac">BAC</div>
        <div class="kurs-mitte">
          <div class="kurs-titel"><?= $e($T['bacTitel']) ?></div>
          <div class="kurs-status <?= $hatBac ? 'ok' : 'frei' ?>"><?= $e($hatBac ? $T['frei'] : $T['videoGratis']) ?> · Deutsch Bac</div>
          <p class="kurs-text"><?= $e($hatBac ? $T['bacOffen'] : $T['bacZu']) ?></p>
          <?php if ($hatBac): ?>
            <a class="btn-li" href="bac-erklaerung.php"><?= $e($T['weiter']) ?></a>
          <?php else: ?>
            <a class="btn-li" href="kaufen.php?kurs=bac"><?= $e($T['kaufen']) ?></a>
          <?php endif; ?>
        </div>
      </div>

      <div class="kurs">
        <div class="logo logo-2as">2AS</div>
        <div class="kurs-mitte">
          <div class="kurs-titel"><?= $e($T['asTitel']) ?></div>
          <div class="kurs-status <?= $hat2as ? 'ok' : 'frei' ?>"><?= $e($hat2as ? $T['frei'] : $T['videoGratis']) ?> · Deutsch Bac</div>
          <p class="kurs-text"><?= $e($hat2as ? $T['asOffen'] : $T['asZu']) ?></p>
          <?php if ($hat2as): ?>
            <a class="btn-li" href="2as-lektionen.php"><?= $e($T['weiter']) ?></a>
          <?php else: ?>
            <a class="btn-li" href="kaufen.php?kurs=2as"><?= $e($T['kaufen']) ?></a>
          <?php endif; ?>
        </div>
      </div>

      <div class="kurs">
        <div class="logo logo-termin">1:1</div>
        <div class="kurs-mitte">
          <div class="kurs-titel"><?= $e($T['terminTitel']) ?></div>
          <div class="kurs-status <?= ($hatBac || $hat2as) ? 'ok' : 'frei' ?>"><?= $e(($hatBac || $hat2as) ? $T['buchbar'] : $T['nurKaeufer']) ?> · Deutsch Bac</div>
          <p class="kurs-text"><?= $e($T['terminText']) ?></p>
          <a class="btn-li btn-li-zweit" href="termine.php"><?= $e($T['terminBuchen']) ?></a>
        </div>
      </div>
    </div></section>

    <!-- Daten bearbeiten -->
    <section class="card"><div class="card-in">
      <h2><?= $e($T['meineDaten']) ?></h2>
      <p class="sub"><?= $e($T['datenText']) ?></p>

      <?php if ($errors): ?>
        <div class="errors"><ul>
          <?php foreach ($errors as $error): ?><li><?= $e($error) ?></li><?php endforeach; ?>
        </ul></div>
      <?php endif; ?>
      <?php if ($success): ?><div class="success"><?= $e($T['gespeichert']) ?></div><?php endif; ?>

      <form method="post" action="profile.php" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>

        <div class="avatar-row">
          <?php if ($avatarDisplayUrl): ?>
            <img class="avatar" src="<?= $avatarDisplayUrl ?>?v=<?= time() ?>" alt="">
          <?php else: ?>
            <div class="avatar"><?= $e($initial) ?></div>
          <?php endif; ?>
          <div>
            <label for="avatar" class="file-btn"><?= $e($T['bildAendern']) ?></label>
            <input type="file" id="avatar" name="avatar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" style="display:none">
            <span class="hint" id="avatar-hint"><?= $e($T['bildHint']) ?></span>
          </div>
        </div>

        <div class="grid-2">
          <div class="field">
            <label><?= $e($T['name']) ?></label>
            <input type="text" value="<?= $e((string) $user['name']) ?>" disabled>
          </div>
          <div class="field">
            <label><?= $e($T['email']) ?></label>
            <input type="text" value="<?= $e((string) $user['email']) ?>" disabled>
          </div>
        </div>

        <div class="grid-2">
          <div class="field">
            <label for="birth_date"><?= $e($T['geburt']) ?></label>
            <input type="date" id="birth_date" name="birth_date" max="<?= date('Y-m-d') ?>" value="<?= $e($form['birth_date']) ?>">
          </div>
          <div class="field">
            <label for="phone"><?= $e($T['telefon']) ?></label>
            <input type="tel" id="phone" name="phone" maxlength="30" placeholder="0555 12 34 56" value="<?= $e($form['phone']) ?>">
          </div>
        </div>

        <div class="grid-2">
          <div class="field">
            <label for="wilaya"><?= $e($T['wilaya']) ?></label>
            <select id="wilaya" name="wilaya">
              <option value=""><?= $e($T['waehlen']) ?></option>
              <?php foreach (WILAYAS as $w): ?>
                <option value="<?= $e($w) ?>" <?= $form['wilaya'] === $w ? 'selected' : '' ?>><?= $e($w) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="track"><?= $e($T['richtung']) ?></label>
            <select id="track" name="track">
              <?php foreach (TRACKS as $value => $label): ?>
                <option value="<?= $e($value) ?>" <?= $form['track'] === $value ? 'selected' : '' ?>><?= $e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid-2">
          <div class="field">
            <label for="school_name"><?= $e($T['schule']) ?></label>
            <input type="text" id="school_name" name="school_name" maxlength="190" value="<?= $e($form['school_name']) ?>">
          </div>
          <div class="field">
            <label for="preferred_lang"><?= $e($T['sprache']) ?></label>
            <select id="preferred_lang" name="preferred_lang">
              <?php foreach (PREFERRED_LANGS as $value => $label): ?>
                <option value="<?= $e($value) ?>" <?= $form['preferred_lang'] === $value ? 'selected' : '' ?>><?= $e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="field">
          <label for="bio"><?= $e($T['ueberMich']) ?></label>
          <textarea id="bio" name="bio" maxlength="1000" placeholder="<?= $e($T['ueberMichPh']) ?>"><?= $e($form['bio']) ?></textarea>
        </div>

        <button type="submit" class="btn"><?= $e($T['speichern']) ?></button>
      </form>
    </div></section>
  </div>
<script>
(function () {
  // Große Handy-Fotos (oft > 2 MB) würden serverseitig abgelehnt.
  // Darum hier im Browser auf max. 900x900 verkleinern (Qualität 92),
  // bevor das Formular abgeschickt wird. Schlägt das fehl, bleibt die
  // Originaldatei unverändert und der Server entscheidet wie bisher.
  var input = document.getElementById('avatar');
  var hint  = document.getElementById('avatar-hint');
  if (!input || !window.DataTransfer || !window.createImageBitmap) return;
  var hintOriginal = hint ? hint.textContent : '';
  var txtArbeiten  = <?= json_encode($istAr ? 'جارٍ تجهيز الصورة…' : 'Bild wird vorbereitet …') ?>;
  var txtFertig    = <?= json_encode($istAr ? 'الصورة جاهزة ✓ اضغط «حفظ التغييرات».' : 'Bild bereit ✓ Jetzt „Änderungen speichern“ drücken.') ?>;

  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file || file.size <= 1800 * 1024) return; // klein genug
    if (hint) hint.textContent = txtArbeiten;
    createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bmp) {
      var side   = Math.min(bmp.width, bmp.height);
      var target = Math.min(900, side); // nie hochskalieren
      var canvas = document.createElement('canvas');
      canvas.width = target; canvas.height = target;
      var ctx = canvas.getContext('2d');
      ctx.drawImage(bmp, (bmp.width - side) / 2, (bmp.height - side) / 2, side, side, 0, 0, target, target);
      if (bmp.close) bmp.close();
      canvas.toBlob(function (blob) {
        if (!blob) { if (hint) hint.textContent = hintOriginal; return; }
        var dt = new DataTransfer();
        dt.items.add(new File([blob], 'profilbild.jpg', { type: 'image/jpeg' }));
        input.files = dt.files;
        if (hint) hint.textContent = txtFertig;
      }, 'image/jpeg', 0.92);
    }).catch(function () { if (hint) hint.textContent = hintOriginal; });
  });
})();
</script>
</body>
</html>
