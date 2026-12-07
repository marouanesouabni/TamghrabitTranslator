const DEFAULT_URL = "http://127.0.0.1:8081/Translator-1.0-SNAPSHOT/api/translate";
const $ = (id) => document.getElementById(id);
let busy = false;

async function getSettings() {
  const s = await chrome.storage.local.get(["url", "user", "password"]);
  return { url: s.url || DEFAULT_URL, user: s.user || "", password: s.password || "" };
}

function setStatus(message, type = "") {
  const status = $("status");
  status.textContent = message;
  status.className = type;
}

function updateCount() {
  $("count").textContent = $("source").value.length;
}

async function translate() {
  const text = $("source").value.trim();
  if (!text || busy) return;

  const { url, user, password } = await getSettings();
  if (!user || !password) {
    setStatus("Renseigne l'utilisateur et le mot de passe dans Paramètres.", "error");
    $("settings").open = true;
    return;
  }

  busy = true;
  $("translate").disabled = true;
  $("result").textContent = "";
  setStatus("Traduction en cours…", "loading");

  try {
    const response = await fetch(url, {
      method: "POST",
      credentials: "omit",
      signal: AbortSignal.timeout(45000),
      headers: {
        "Content-Type": "application/json",
        "Authorization": "Basic " + btoa(user + ":" + password)
      },
      body: JSON.stringify({ text })
    });
    if (response.status === 401) throw new Error("Identifiants incorrects.");
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error || "Erreur HTTP " + response.status);

    $("result").textContent = data.translation;
    setStatus("");
    await addHistory(text, data.translation);
  } catch (e) {
    const message = e.name === "TimeoutError" ? "Le serveur met trop de temps à répondre."
      : e.message === "Failed to fetch" ? "Serveur injoignable. WildFly est-il démarré ?"
      : e.message;
    setStatus(message, "error");
  } finally {
    busy = false;
    $("translate").disabled = false;
  }
}

async function addHistory(source, translation) {
  const { history = [] } = await chrome.storage.local.get("history");
  const next = [{ source, translation }, ...history.filter((h) => h.source !== source)].slice(0, 5);
  await chrome.storage.local.set({ history: next });
  renderHistory(next);
}

function renderHistory(items) {
  const list = $("history");
  list.textContent = "";
  $("historySection").hidden = items.length === 0;
  for (const item of items) {
    const li = document.createElement("li");
    const src = document.createElement("span");
    src.className = "h-src";
    src.textContent = item.source;
    const tr = document.createElement("span");
    tr.className = "h-tr";
    tr.dir = "rtl";
    tr.textContent = item.translation;
    li.append(src, tr);
    li.addEventListener("click", () => {
      $("source").value = item.source;
      updateCount();
      $("result").textContent = item.translation;
      setStatus("");
    });
    list.append(li);
  }
}

async function copyResult() {
  const text = $("result").textContent.trim();
  if (!text) return;
  await navigator.clipboard.writeText(text);
  setStatus("Copié ✓", "ok");
  setTimeout(() => setStatus(""), 1500);
}

let currentAudio = null;

function speakWithBrowser(text) {
  speechSynthesis.cancel();
  const utterance = new SpeechSynthesisUtterance(text);
  const voice = speechSynthesis.getVoices().find((v) => v.lang.toLowerCase().startsWith("ar"));
  if (voice) {
    utterance.voice = voice;
    utterance.lang = voice.lang;
  } else {
    utterance.lang = "ar";
    setStatus("Audio indisponible : aucune voix arabe sur cet ordinateur.", "error");
    setTimeout(() => setStatus(""), 4000);
  }
  speechSynthesis.speak(utterance);
}

async function speak() {
  const text = $("result").textContent.trim();
  if (!text) return;
  if (currentAudio) {
    currentAudio.pause();
    currentAudio = null;
  }

  const { url, user, password } = await getSettings();
  const speakUrl = url.replace(/\/translate$/, "/speak");
  setStatus("Préparation de l'audio…", "loading");

  try {
    const response = await fetch(speakUrl, {
      method: "POST",
      credentials: "omit",
      signal: AbortSignal.timeout(60000),
      headers: {
        "Content-Type": "application/json",
        "Authorization": "Basic " + btoa(user + ":" + password)
      },
      body: JSON.stringify({ text })
    });
    if (!response.ok) {
      const data = await response.json().catch(() => ({}));
      throw new Error(data.error || "Erreur HTTP " + response.status);
    }
    const objectUrl = URL.createObjectURL(await response.blob());
    currentAudio = new Audio(objectUrl);
    currentAudio.addEventListener("ended", () => URL.revokeObjectURL(objectUrl));
    await currentAudio.play();
    setStatus("");
  } catch (e) {
    console.warn("Audio serveur indisponible :", e.message);
    setStatus("");
    speakWithBrowser(text);
  }
}

async function loadPending() {
  const { pendingText } = await chrome.storage.session.get("pendingText");
  if (pendingText) {
    $("source").value = pendingText;
    updateCount();
    await chrome.storage.session.remove("pendingText");
    translate();
  }
}

$("translate").addEventListener("click", translate);
$("copy").addEventListener("click", copyResult);
$("speak").addEventListener("click", speak);
$("source").addEventListener("input", updateCount);
$("source").addEventListener("keydown", (e) => {
  if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) translate();
});
$("clear").addEventListener("click", () => {
  $("source").value = "";
  $("result").textContent = "";
  setStatus("");
  updateCount();
  $("source").focus();
});
$("save").addEventListener("click", async () => {
  await chrome.storage.local.set({
    url: $("url").value.trim() || DEFAULT_URL,
    user: $("user").value.trim(),
    password: $("password").value
  });
  setStatus("Paramètres enregistrés ✓", "ok");
  setTimeout(() => setStatus(""), 1500);
});

chrome.storage.onChanged.addListener((changes, area) => {
  if (area === "session" && changes.pendingText && changes.pendingText.newValue) loadPending();
});

(async () => {
  const s = await getSettings();
  $("url").value = s.url;
  $("user").value = s.user;
  const { history = [] } = await chrome.storage.local.get("history");
  renderHistory(history);
  loadPending();
})();
