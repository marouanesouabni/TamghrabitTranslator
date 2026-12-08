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
    <style>
        :root {
            --cream: #faf4e8;
            --paper: #fffdf8;
            --ink: #1c2433;
            --muted: #555e71;
            --blue: #24449b;
            --deep-blue: #183477;
            --saffron: #e8a33d;
            --terracotta: #c4553b;
            --line: #e3d9c5;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: var(--ink);
            background: var(--cream);
            font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
            line-height: 1.55;
        }

        .shell {
            width: min(100% - 3rem, 72rem);
            margin-inline: auto;
        }

        .masthead {
            background: var(--deep-blue);
            color: #fff;
            border-block-end: 4px solid var(--terracotta);
        }

        .masthead .shell {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            min-height: 4.75rem;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: .75rem;
            font-weight: 750;
        }

        .brand::before {
            content: "";
            width: .8rem;
            height: .8rem;
            flex: none;
            background: var(--saffron);
            transform: rotate(45deg);
        }

        .brand-darija {
            color: #ffd586;
            font-size: 1.35rem;
        }

        main {
            padding-block: clamp(2.75rem, 8vw, 6rem);
        }

        h1, h2, p {
            margin: 0;
        }

        h1 {
            max-width: 18ch;
            margin-block-end: clamp(1.5rem, 3vw, 2.5rem);
            color: var(--deep-blue);
            font-size: clamp(2.2rem, 5vw, 4rem);
            font-weight: 780;
            letter-spacing: -.055em;
            line-height: 1.08;
        }

        .translator {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            overflow: hidden;
            border: 1px solid var(--line);
            border-radius: 1.15rem;
            background: var(--paper);
            box-shadow: 0 16px 40px #42322a14;
        }

        .panel {
            display: flex;
            flex-direction: column;
            gap: 1rem;
            min-width: 0;
            padding: clamp(1.15rem, 3vw, 2rem);
        }

        .panel-title {
            font-size: 1.05rem;
            font-weight: 700;
        }

        .result {
            border-inline-start: 1px solid var(--line);
            background: #f2f5ff;
        }

        textarea,
        .translation-box {
            min-height: 12rem;
            padding: 1rem;
            overflow-wrap: anywhere;
            border: 1px solid var(--line);
            border-radius: .75rem;
            background: #fff;
        }

        textarea {
            display: block;
            width: 100%;
            resize: vertical;
            color: var(--ink);
            font: inherit;
        }

        textarea::placeholder,
        .placeholder {
            color: var(--muted);
        }

        .translation-box {
            border-color: #cfd8ef;
        }

        .translation {
            white-space: pre-wrap;
            color: var(--deep-blue);
            font-size: clamp(1.35rem, 2.5vw, 1.9rem);
            line-height: 1.65;
        }

        button {
            align-self: flex-start;
            min-height: 2.9rem;
            padding: .65rem 1.4rem;
            border: 0;
            border-radius: .6rem;
            background: var(--blue);
            color: #fff;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        button:hover {
            background: var(--deep-blue);
        }

        :is(textarea, button):focus-visible {
            outline: 3px solid var(--blue);
            outline-offset: 3px;
        }

        .notice {
            padding: .8rem 1rem;
            overflow-wrap: anywhere;
            border-inline-start: 4px solid var(--terracotta);
            border-radius: .4rem;
            background: #fcece4;
            color: #812b23;
        }

        @media (max-width: 42rem) {
            .shell {
                width: calc(100% - 2rem);
            }

            .translator {
                grid-template-columns: minmax(0, 1fr);
            }

            .result {
                border-inline-start: 0;
                border-block-start: 1px solid var(--line);
            }

            textarea,
            .translation-box {
                min-height: 9rem;
            }
        }
    </style>
</head>
<body>
    <header class="masthead">
        <div class="shell">
            <span class="brand">Tamghrabit Translator</span>
            <span class="brand-darija" lang="ar-MA" dir="rtl">تمغربيت</span>
        </div>
    </header>

    <main class="shell">
        <h1>Traduire en darija marocaine</h1>

        <div class="translator">
            <form class="panel" method="post">
                <label class="panel-title" for="text">Texte à traduire</label>
                <textarea id="text" name="text" rows="5" dir="auto"
                          placeholder="Écris ou colle ton texte ici…" required><?= escape($text) ?></textarea>
                <button type="submit">Traduire</button>

                <?php if ($error !== ''): ?>
                    <p class="notice" role="alert"><?= escape($error) ?></p>
                <?php endif; ?>
            </form>

            <section class="panel result" aria-labelledby="result-title">
                <h2 class="panel-title" id="result-title">Traduction en darija</h2>

                <div class="translation-box">
                    <?php if ($translation !== ''): ?>
                        <p class="translation" lang="ar-MA" dir="rtl"><?= escape($translation) ?></p>
                    <?php else: ?>
                        <p class="placeholder">La traduction s’affichera ici.</p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </main>
</body>
</html>