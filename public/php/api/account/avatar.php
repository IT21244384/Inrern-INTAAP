<?php
/** GET streams the signed-in user's photo. POST multipart "avatar" replaces it, or POST JSON {remove:true} removes it. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Files;
$user = Api::requireUser();
$types = array_flip(Files::IMAGES);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!$user['avatar']) {
        Api::fail('No photo.', 404);
    }
    Files::send($user['avatar'], $types[pathinfo($user['avatar'], PATHINFO_EXTENSION)] ?? 'image/png', 'avatar');
}
Api::method('POST');
$new = null;
if (empty(Api::input()['remove'])) {
    $new = Files::receive('avatar', Files::IMAGES, 3, 'PNG, JPG and WebP')['stored'];
}
DB::update('users', ['avatar' => $new], $user['id'], $user['account_company_id']);
if ($user['avatar']) {
    @unlink(Files::dir() . '/' . basename($user['avatar']));
}
Api::ok(['user' => Api::currentUser()], $new ? 'Photo updated.' : 'Photo removed.');
