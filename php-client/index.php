<?php

declare(strict_types=1);

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function translate(string $text): string
{
    $url = getenv('TRANSLATOR_URL')
        ?: 'http://127.0.0.1:8081/Translator-1.0-SNAPSHOT/api/translate';
    $user = getenv('TRANSLATOR_USER') ?: 'translator';
    $password = getenv('TRANSLATOR_PASSWORD');

    if ($password === false || $password === '') {
        throw new RuntimeException('Configure la variable TRANSLATOR_PASSWORD côté PHP.');
    }

    if (!extension_loaded('curl')) {
        throw new RuntimeException('L’extension PHP cURL est nécessaire.');
    }

    $payload = json_encode(
        ['text' => $text],
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );

    $request = curl_init($url);
    if ($request === false) {
        throw new RuntimeException('Impossible d’initialiser la requête HTTP.');
    }

    curl_setopt_array($request, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $user . ':' . $password,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 60,
    ]);

    $body = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    $failed = $body === false;
    curl_close($request);

    if ($failed) {
        throw new RuntimeException('Impossible de joindre WildFly ou délai dépassé.');
    }

    if ($status === 401) {
        throw new RuntimeException('Identifiants WildFly incorrects.');
    }

    $data = json_decode($body, true);

    if ($status !== 200) {
        throw new RuntimeException("Le service de traduction a répondu HTTP $status.");
    }

    $translation = is_array($data) ? ($data['translation'] ?? null) : null;
    if (!is_string($translation) || trim($translation) === '') {
        throw new RuntimeException('Le serveur n’a renvoyé aucune traduction.');
    }

    return $translation;
}

$submittedText = $_POST['text'] ?? '';
$text = is_string($submittedText) ? trim($submittedText) : '';
$translation = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if ($text === '') {
        $error = 'Saisis un texte à traduire.';
    } else {
        try {
            $translation = translate($text);
        } catch (RuntimeException | JsonException $exception) {
            $error = $exception->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tamghrabit Translator</title>
</head>
<body>
    <main>
        <h1>Tamghrabit Translator</h1>

        <form method="post">
            <label for="text">Texte à traduire</label>
            <p>
                <textarea id="text" name="text" rows="5" cols="50"
                          dir="auto" required><?= escape($text) ?></textarea>
            </p>
            <button type="submit">Traduire</button>
        </form>

        <?php if ($error !== ''): ?>
            <p role="alert"><?= escape($error) ?></p>
        <?php endif; ?>

        <?php if ($translation !== ''): ?>
            <h2>Traduction en darija</h2>
            <p lang="ar" dir="rtl"><?= escape($translation) ?></p>
        <?php endif; ?>
    </main>
</body>
</html>
