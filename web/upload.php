<?php
// CSE323 project - file upload handling and image manipulation.
//
// What this page does:
//   1. Shows a form to choose a file.
//   2. Checks the uploaded file: upload error, size, extension, real file type.
//   3. Saves it in the folder "uploads" under a safe name.
//   4. If it is an image, makes two new images from it with the GD library:
//      a small copy (300 pixels wide) and a grey copy.

$UPLOAD_DIR = __DIR__ . '/uploads';
$MAX_BYTES  = 2 * 1024 * 1024;   // 2 MB, the default limit of PHP (upload_max_filesize)
$ALLOWED    = [                  // extension => real file type it must have
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'pdf'  => 'application/pdf',
    'txt'  => 'text/plain',
];

$message = '';
$saved   = [];

function load_image($path, $type) {
    if ($type === 'image/jpeg') return imagecreatefromjpeg($path);
    if ($type === 'image/png')  return imagecreatefrompng($path);
    if ($type === 'image/gif')  return imagecreatefromgif($path);
    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $file = $_FILES['file'] ?? null;

    if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
        $message = 'No file was chosen.';
    } elseif ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE
              || $file['size'] > $MAX_BYTES) {
        $message = 'Refused: the file is larger than 2 MB.';
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $message = 'The upload failed (error code ' . $file['error'] . ').';
    } else {
        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);

        if (!isset($ALLOWED[$ext])) {
            $message = 'Refused: files of type ".' . htmlspecialchars($ext) . '" are not allowed.';
        } elseif ($ALLOWED[$ext] !== $type) {
            $message = 'Refused: the file says it is .' . htmlspecialchars($ext)
                     . ' but its real type is ' . htmlspecialchars($type) . '.';
        } else {
            // A safe name: the time, then only letters, digits, dot, dash and underscore.
            $base = preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $name = date('Ymd-His') . '_' . substr($base, 0, 40);
            $dest = "$UPLOAD_DIR/$name.$ext";

            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                $message = 'The server could not save the file. Check the owner of the uploads folder.';
            } else {
                $message = 'Saved.';
                $saved['The file as uploaded'] = "uploads/$name.$ext";

                // Image manipulation.
                if (strpos($type, 'image/') === 0 && function_exists('imagescale')) {
                    $image = load_image($dest, $type);
                    if ($image !== false) {
                        $small = imagescale($image, 300);            // 300 pixels wide, height follows
                        imagejpeg($small, "$UPLOAD_DIR/{$name}_small.jpg", 85);
                        $saved['Small copy, 300 pixels wide'] = "uploads/{$name}_small.jpg";

                        imagefilter($small, IMG_FILTER_GRAYSCALE);
                        imagejpeg($small, "$UPLOAD_DIR/{$name}_grey.jpg", 85);
                        $saved['Grey copy'] = "uploads/{$name}_grey.jpg";

                        $message = 'Saved. Two new images were made from it.';
                    }
                } elseif (strpos($type, 'image/') === 0) {
                    $message = 'Saved. No new images were made: the GD library (php-gd) is not installed.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Upload a file - CSE323 Project</title>
  <style>
    body { font-family: sans-serif; max-width: 640px; margin: 40px auto; padding: 0 16px; }
    .message { padding: 10px 14px; background: #eef; border-left: 4px solid #446; }
    img { max-width: 300px; display: block; margin: 6px 0 18px; border: 1px solid #ccc; }
  </style>
</head>
<body>
  <h1>Upload a file</h1>
  <p>Allowed: jpg, png, gif, pdf, txt. At most 2 MB.</p>

  <form method="post" enctype="multipart/form-data">
    <input type="file" name="file" required>
    <button type="submit">Upload</button>
  </form>

  <?php if ($message !== ''): ?>
    <p class="message"><?= htmlspecialchars($message) ?></p>
  <?php endif; ?>

  <?php foreach ($saved as $label => $path): ?>
    <p><b><?= htmlspecialchars($label) ?>:</b>
       <a href="<?= htmlspecialchars($path) ?>"><?= htmlspecialchars($path) ?></a></p>
    <?php if (preg_match('/\.(jpe?g|png|gif)$/', $path)): ?>
      <img src="<?= htmlspecialchars($path) ?>" alt="">
    <?php endif; ?>
  <?php endforeach; ?>

  <p><a href="uploads/">All uploaded files</a> &middot; <a href="index.html">Home</a></p>
</body>
</html>
