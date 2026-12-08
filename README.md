# Tamghrabit Translator

Tamghrabit Translator traduit du texte vers la darija marocaine, en écriture arabe. Les clients envoient le texte à un service REST Jakarta EE déployé sur WildFly. Le service appelle l’API Gemini et renvoie la traduction au client.

Ce projet a été réalisé dans le cadre du **Mini Project 2 — LLM-powered RESTful Web Service** du Pr. El Habib Nfaoui.

**Exemple de traduction** — « Where is the train station? » → « فين كاين محطة القطار؟ »

## Structure du dépôt

| Dossier | Contenu |
| --- | --- |
| [`Translator/`](Translator/) | Service Jakarta REST, empaqueté en WAR avec Maven et déployé sur WildFly |
| [`chrome-extension/`](chrome-extension/) | Extension Chrome Manifest V3 avec menu contextuel et panneau latéral |
| [`python-client/`](python-client/) | Client Python en ligne de commande |
| [`php-client/`](php-client/) | Formulaire web PHP qui appelle le service côté serveur |
| [`mobile-app/`](mobile-app/) | Application React Native avec Expo |

## Lancer le service

Il faut un **JDK 21**, Maven, **WildFly 40.0.1.Final** et une clé API Gemini. Le projet utilise l’API Jakarta EE 11 et compile le code avec la cible Java 17. Les commandes ci-dessous utilisent Bash sur Ubuntu.

### 1. Créer le compte WildFly

```bash
git clone https://github.com/marouanesouabni/TamghrabitTranslator.git
cd TamghrabitTranslator

export WILDFLY_HOME="$HOME/wildfly-40.0.1.Final"
"$WILDFLY_HOME/bin/add-user.sh"
```

Adapte `WILDFLY_HOME` au dossier où WildFly est installé. Dans l’assistant, choisis **b) Application User**, saisis `translator` comme nom d’utilisateur, choisis un mot de passe et indique `translator` dans le champ des groupes.

Le fichier [`web.xml`](Translator/src/main/webapp/WEB-INF/web.xml) protège les routes `/api/*` par HTTP Basic et exige le rôle `translator`. Utilise un compte de test et un réseau de confiance pour les exemples HTTP de développement. En déploiement, utilise HTTPS pour protéger les identifiants Basic Auth.

### 2. Construire et démarrer

Depuis la racine du dépôt, dans le même terminal que celui utilisé pour définir `WILDFLY_HOME` :

```bash
mvn -f Translator/pom.xml clean package &&
  cp Translator/target/Translator-1.0-SNAPSHOT.war "$WILDFLY_HOME/standalone/deployments/"
```

Après la création du WAR, lance WildFly depuis ce terminal. La commande de saisie masque la clé.

```bash
read -rsp 'Clé Gemini : ' GEMINI_API_KEY
printf '\n'
export GEMINI_API_KEY
"$WILDFLY_HOME/bin/standalone.sh" -Djboss.http.port=8081
```

`GEMINI_API_KEY` est une variable d’environnement du processus WildFly. En déploiement, configure-la dans le gestionnaire de secrets de l’hébergeur ou dans l’environnement du service qui lance WildFly. Garde sa valeur hors de Git et des clients.

### 3. Tester la traduction

Garde WildFly ouvert et lance la commande suivante dans un second terminal. Saisis le mot de passe du compte WildFly quand cURL le demande.

```bash
curl -i --user translator \
  'http://127.0.0.1:8081/Translator-1.0-SNAPSHOT/api/translate' \
  -H 'Content-Type: application/json' \
  --data '{"text":"Where is the train station?"}'
```

La réponse attendue est `200 OK`, avec un résultat de ce type :

```json
{"translation":"فين كاين محطة القطار؟"}
```

Dans Postman, sélectionne **POST**, saisis la même URL, choisis **Basic Auth** dans **Authorization**, puis envoie le même JSON dans **Body** → **raw** → **JSON**.

Pour vérifier l’authentification, relance la requête cURL en retirant `--user translator`. Le service doit répondre `401 Unauthorized`. Avec des identifiants valides, un champ `text` vide ou manquant entraîne une réponse `400 Bad Request`.

## Utiliser les clients

### Extension Chrome

1. Ouvre `chrome://extensions` et active le **mode développeur**.
2. Clique sur **Charger l’extension non empaquetée** et sélectionne le dossier `chrome-extension`.
3. Sur une page web, sélectionne une phrase, fais un clic droit et choisis **Traduire en Darija**. Le panneau latéral s’ouvre avec le texte sélectionné.
4. Au premier essai, enregistre le compte WildFly dans les **Paramètres** du panneau puis relance la traduction. L’URL par défaut pointe vers WildFly sur `127.0.0.1:8081`.

Si tu changes l’adresse du service, mets à jour l’URL dans les paramètres de l’extension et adapte si nécessaire les permissions d’hôte dans [`manifest.json`](chrome-extension/manifest.json). Recharge ensuite l’extension.

### Python

Depuis la racine du dépôt :

```bash
cd python-client
python3 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
python translate_client.py --user translator "Where is the train station?"
```

Le script demande le mot de passe WildFly et affiche la traduction dans le terminal. Il accepte aussi le texte depuis l’entrée standard.

```bash
printf '%s\n' 'Good morning, how are you?' | python translate_client.py --user translator
```

Pour cibler un autre serveur, utilise `--url` ou la variable `TRANSLATOR_URL`.

### PHP

Il faut PHP en ligne de commande et son extension cURL. Depuis la racine du dépôt :

```bash
read -rsp 'Mot de passe WildFly : ' TRANSLATOR_PASSWORD
printf '\n'
TRANSLATOR_USER=translator TRANSLATOR_PASSWORD="$TRANSLATOR_PASSWORD" \
  php -S 127.0.0.1:8082 -t php-client
```

Ouvre [le formulaire PHP](http://127.0.0.1:8082) et soumets une phrase. PHP envoie la requête à WildFly sur le port `8081`. Si l’API est ailleurs, fournis aussi `TRANSLATOR_URL` au processus PHP avec l’URL complète de traduction.

### React Native avec Expo

Pour un téléphone physique, connecte le téléphone et l’ordinateur au même réseau Wi-Fi. Redémarre WildFly avec les options suivantes dans un terminal où `WILDFLY_HOME` et `GEMINI_API_KEY` sont exportées :

```bash
"$WILDFLY_HOME/bin/standalone.sh" -b 0.0.0.0 -Djboss.http.port=8081
```

Depuis la racine du dépôt, dans un autre terminal :

```bash
cd mobile-app
npm ci
cp -n .env.example .env.local
ip -br -4 addr
```

Dans `mobile-app/.env.local`, remplace l’adresse et le port de l’exemple par l’IPv4 Wi-Fi de l’ordinateur et le port utilisé par WildFly. Voici un exemple pour une machine qui aurait l’adresse `192.168.1.42` :

```dotenv
EXPO_PUBLIC_TRANSLATOR_URL=http://192.168.1.42:8081/Translator-1.0-SNAPSHOT/api/translate
```

`127.0.0.1` désigne le téléphone lui-même lorsqu’on ouvre l’application sur le téléphone. Le port `8081` est celui de l’API. Le port `8084` ci-dessous est celui de Metro, qui fournit le code de l’application à Expo Go.

```bash
npx expo start --go --port 8084
```

Scanne le QR code avec Expo Go sur Android, ou avec l’appareil photo sur iOS. Au premier lancement, l’application demande le mot de passe du compte `translator` et le conserve avec Expo SecureStore. La variable `EXPO_PUBLIC_TRANSLATOR_URL` contient uniquement une adresse. Expo rend les variables `EXPO_PUBLIC_*` accessibles dans l’application.

## Routes REST

Les chemins sont relatifs à l’URL de base `http://127.0.0.1:8081/Translator-1.0-SNAPSHOT`. Les deux routes acceptent un objet JSON `{"text":"…"}` avec HTTP Basic.

| Méthode et route | Réponse en cas de succès |
| --- | --- |
| `POST /api/translate` | `200 OK` avec un objet JSON contenant `translation` |
| `POST /api/speak` | `200 OK` avec l’audio `audio/wav` |

L’extension propose d’écouter le résultat en darija. Le bouton de lecture envoie le texte traduit à `/api/speak`, qui appelle le service de synthèse vocale de Gemini. Cette fonction dépend du quota de synthèse vocale. Si Gemini répond `429 RESOURCE_EXHAUSTED`, l’API renvoie actuellement une erreur `502` en JSON avec le détail fourni par Gemini.

## Livrables

Le dépôt contient le service Maven et les sources de l’extension Chrome et des clients Python, PHP et React Native. Les diagrammes UML de classes et de déploiement ainsi que la vidéo de démonstration de cinq minutes restent à joindre au livrable final.
