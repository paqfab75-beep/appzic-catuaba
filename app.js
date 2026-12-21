const STORAGE_KEY = "appzic-catuaba.library.v1";
const SELECTED_KEY = "appzic-catuaba.selected-song";
const DB_NAME = "appzic-catuaba-audio";
const DB_STORE = "audio";

const elements = {
  songSelect: document.getElementById("songSelect"),
  newSongButton: document.getElementById("newSongButton"),
  deleteSongButton: document.getElementById("deleteSongButton"),
  songTitle: document.getElementById("songTitle"),
  playButton: document.getElementById("playButton"),
  stopButton: document.getElementById("stopButton"),
  status: document.getElementById("status"),
  addTrackButton: document.getElementById("addTrackButton"),
  trackList: document.getElementById("trackList")
};

const memoryAudio = new Map();
const meterElements = new Map();
let library = { songs: [] };
let selectedSongId = null;
let audioContext = null;
let masterGain = null;
let sources = [];
let gains = new Map();
let analysers = new Map();
let meterFrame = null;
let isPlaying = false;
let isLoading = false;

function createId(prefix) {
  if (globalThis.crypto && typeof globalThis.crypto.randomUUID === "function") {
    return `${prefix}-${globalThis.crypto.randomUUID()}`;
  }
  return `${prefix}-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

function clamp(value, min, max) {
  return Math.min(max, Math.max(min, value));
}

function normalizeVolume(value) {
  const number = Number(value);
  return clamp(Number.isFinite(number) ? number : 1, 0, 1);
}

function escapeHtml(value) {
  const characters = {
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    "\"": "&quot;",
    "'": "&#39;"
  };
  return String(value).replace(/[&<>"']/g, character => characters[character]);
}

function createTrack(name) {
  return {
    id: createId("track"),
    name,
    src: "",
    audioName: "",
    muted: false,
    solo: false,
    volume: 1
  };
}

function createSong(title) {
  return {
    id: createId("song"),
    title,
    tracks: [
      createTrack("Batterie"),
      createTrack("Basse"),
      createTrack("Guitare"),
      createTrack("Chant")
    ]
  };
}

function createDefaultLibrary() {
  return { songs: [createSong("Ma première chanson")] };
}

function normalizeLibrary(data) {
  if (!data || !Array.isArray(data.songs)) {
    throw new Error("Le fichier de chansons est invalide.");
  }

  const songs = data.songs
    .filter(song => song && typeof song === "object")
    .map(song => ({
      id: String(song.id || createId("song")),
      title: String(song.title || "Sans titre"),
      tracks: Array.isArray(song.tracks)
        ? song.tracks
            .filter(track => track && typeof track === "object")
            .map(track => ({
              id: String(track.id || createId("track")),
              name: String(track.name || "Piste"),
              src: typeof track.src === "string" ? track.src : "",
              audioName: typeof track.audioName === "string" ? track.audioName : "",
              muted: Boolean(track.muted),
              solo: Boolean(track.solo),
              volume: normalizeVolume(track.volume)
            }))
        : []
    }));

  if (!songs.length) {
    throw new Error("La bibliothèque ne contient aucune chanson.");
  }

  return { songs };
}

function readSavedLibrary() {
  try {
    const saved = localStorage.getItem(STORAGE_KEY);
    return saved ? normalizeLibrary(JSON.parse(saved)) : null;
  } catch {
    return null;
  }
}

function saveLibrary() {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(library));
  } catch {
    setStatus("Les réglages n’ont pas pu être enregistrés dans ce navigateur.", true);
  }
}

function saveSelectedSong() {
  try {
    localStorage.setItem(SELECTED_KEY, selectedSongId);
  } catch {}
}

function getSelectedSong() {
  return (
    library.songs.find(song => song.id === selectedSongId) || library.songs[0]
  );
}

function getTrack(trackId) {
  return getSelectedSong().tracks.find(track => track.id === trackId);
}

async function loadLibrary() {
  const savedLibrary = readSavedLibrary();

  if (savedLibrary) {
    library = savedLibrary;
  } else {
    let serverLibrary = null;
    try {
      const response = await fetch("songs.json", { cache: "no-store" });
      if (response.ok) {
        serverLibrary = normalizeLibrary(await response.json());
      }
    } catch {}
    library = serverLibrary || createDefaultLibrary();
  }

  let savedSelection = null;
  try {
    savedSelection = localStorage.getItem(SELECTED_KEY);
  } catch {}
  selectedSongId = savedSelection;
  if (!library.songs.some(song => song.id === selectedSongId)) {
    selectedSongId = library.songs[0].id;
  }
}

function setStatus(message, isError = false) {
  elements.status.textContent = message;
  elements.status.classList.toggle("error", isError);
}

function updateTransport() {
  elements.playButton.disabled = isLoading || isPlaying;
  elements.stopButton.disabled = !isPlaying;
  elements.playButton.textContent = isLoading
    ? "Chargement…"
    : isPlaying
      ? "En lecture"
      : "Démarrer";
}

function renderSongPicker() {
  elements.songSelect.innerHTML = library.songs
    .map(
      song =>
        `<option value="${escapeHtml(song.id)}">${escapeHtml(song.title)}</option>`
    )
    .join("");
  elements.songSelect.value = selectedSongId;
  elements.deleteSongButton.disabled = library.songs.length <= 1;
}

function renderSongDetails() {
  const song = getSelectedSong();
  elements.songTitle.value = song.title;
}

function trackCardTemplate(track) {
  const hasAudio = Boolean(track.src || track.audioName);
  const sourceLabel = track.audioName
    ? `${track.audioName} (local)`
    : track.src || "Aucun fichier audio";
  const classes = [
    "track-card",
    track.muted ? "muted" : "",
    track.solo ? "solo" : "",
    hasAudio ? "" : "empty"
  ]
    .filter(Boolean)
    .join(" ");

  return `
    <article class="${classes}" data-track-id="${escapeHtml(track.id)}">
      <div class="track-top">
        <input class="track-name" type="text" value="${escapeHtml(track.name)}" maxlength="60" aria-label="Nom de la piste">
        <button class="icon-button" type="button" data-action="remove" aria-label="Supprimer la piste" title="Supprimer la piste">×</button>
      </div>
      <p class="track-source">${escapeHtml(sourceLabel)}</p>
      <div class="track-actions">
        <button class="button small ${track.muted ? "active" : ""}" type="button" data-action="mute" aria-pressed="${track.muted}">${track.muted ? "Son coupé" : "Mute"}</button>
        <button class="button small ${track.solo ? "active" : ""}" type="button" data-action="solo" aria-pressed="${track.solo}">Solo</button>
      </div>
      <label class="volume-label">
        Volume
        <input class="volume-input" type="range" min="0" max="1" step="0.01" value="${track.volume}">
      </label>
      <label class="file-label">
        Audio local
        <input class="audio-input" type="file" accept="audio/*">
      </label>
      <div class="meter" aria-hidden="true"><span class="meter-fill"></span></div>
    </article>
  `;
}

function renderTracks() {
  const song = getSelectedSong();
  meterElements.clear();

  if (!song.tracks.length) {
    elements.trackList.innerHTML =
      '<p class="empty-state">Cette chanson ne contient aucune piste. Ajoutez-en une pour commencer.</p>';
    return;
  }

  elements.trackList.innerHTML = song.tracks
    .map(trackCardTemplate)
    .join("");

  const cards = new Map(
    Array.from(elements.trackList.querySelectorAll(".track-card")).map(card => [
      card.dataset.trackId,
      card
    ])
  );

  song.tracks.forEach(track => {
    const card = cards.get(track.id);
    if (card) {
      meterElements.set(track.id, card.querySelector(".meter-fill"));
    }
  });
}

function renderAll() {
  renderSongPicker();
  renderSongDetails();
  renderTracks();
  updateTransport();
}

function canUseIndexedDB() {
  return typeof indexedDB !== "undefined";
}

function openAudioDatabase() {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open(DB_NAME, 1);
    request.onupgradeneeded = () => {
      const database = request.result;
      if (!database.objectStoreNames.contains(DB_STORE)) {
        database.createObjectStore(DB_STORE);
      }
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

async function putAudio(key, blob) {
  if (!canUseIndexedDB()) {
    memoryAudio.set(key, blob);
    return;
  }

  const database = await openAudioDatabase();
  return new Promise((resolve, reject) => {
    const transaction = database.transaction(DB_STORE, "readwrite");
    transaction.objectStore(DB_STORE).put(blob, key);
    transaction.oncomplete = () => {
      database.close();
      resolve();
    };
    transaction.onerror = () => {
      database.close();
      reject(transaction.error);
    };
  });
}

async function getAudio(key) {
  if (memoryAudio.has(key)) {
    return memoryAudio.get(key);
  }
  if (!canUseIndexedDB()) {
    return null;
  }

  const database = await openAudioDatabase();
  return new Promise((resolve, reject) => {
    const transaction = database.transaction(DB_STORE, "readonly");
    const request = transaction.objectStore(DB_STORE).get(key);
    let result = null;
    request.onsuccess = () => {
      result = request.result || null;
    };
    transaction.oncomplete = () => {
      database.close();
      resolve(result);
    };
    transaction.onerror = () => {
      database.close();
      reject(transaction.error);
    };
  });
}

async function deleteAudio(key) {
  memoryAudio.delete(key);
  if (!canUseIndexedDB()) {
    return;
  }

  const database = await openAudioDatabase();
  return new Promise((resolve, reject) => {
    const transaction = database.transaction(DB_STORE, "readwrite");
    transaction.objectStore(DB_STORE).delete(key);
    transaction.oncomplete = () => {
      database.close();
      resolve();
    };
    transaction.onerror = () => {
      database.close();
      reject(transaction.error);
    };
  });
}

async function getTrackAudio(track) {
  const localAudio = await getAudio(track.id);
  if (localAudio) {
    return localAudio;
  }
  if (!track.src) {
    return null;
  }

  const response = await fetch(track.src, { cache: "no-store" });
  if (!response.ok) {
    throw new Error(`Fichier introuvable : ${track.src}`);
  }
  return response.blob();
}

function updateGain(track) {
  const gain = gains.get(track.id);
  if (!gain || !audioContext) {
    return;
  }

  const song = getSelectedSong();
  const soloActive = song.tracks.some(item => item.solo);
  const audible = !track.muted && (!soloActive || track.solo);
  gain.gain.setTargetAtTime(
    audible ? track.volume : 0,
    audioContext.currentTime,
    0.02
  );
}

function updateAllGains() {
  getSelectedSong().tracks.forEach(updateGain);
}

function resetMeters() {
  meterElements.forEach(fill => {
    fill.style.width = "0%";
  });
}

function stopPlayback() {
  isPlaying = false;
  sources.forEach(source => {
    try {
      source.stop();
    } catch {}
  });
  sources = [];
  gains.clear();
  analysers.clear();

  if (meterFrame) {
    cancelAnimationFrame(meterFrame);
    meterFrame = null;
  }
  resetMeters();

  if (audioContext) {
    audioContext.close().catch(() => {});
    audioContext = null;
  }
  masterGain = null;
  updateTransport();
}

function padBuffer(buffer, length) {
  if (buffer.length >= length) {
    return buffer;
  }

  const padded = audioContext.createBuffer(
    buffer.numberOfChannels,
    length,
    buffer.sampleRate
  );
  for (let channel = 0; channel < buffer.numberOfChannels; channel += 1) {
    padded.getChannelData(channel).set(buffer.getChannelData(channel));
  }
  return padded;
}

function animateMeters() {
  if (!isPlaying) {
    return;
  }

  analysers.forEach((analyser, trackId) => {
    const fill = meterElements.get(trackId);
    if (!fill) {
      return;
    }
    const data = new Uint8Array(analyser.fftSize);
    analyser.getByteTimeDomainData(data);
    let peak = 0;
    for (let index = 0; index < data.length; index += 1) {
      peak = Math.max(peak, Math.abs(data[index] - 128) / 128);
    }
    fill.style.width = `${Math.min(100, peak * 140)}%`;
  });

  meterFrame = requestAnimationFrame(animateMeters);
}

async function startPlayback() {
  if (isLoading || isPlaying) {
    return;
  }

  const song = getSelectedSong();
  const tracksWithAudio = song.tracks.filter(
    track => track.src || track.audioName
  );
  if (!tracksWithAudio.length) {
    setStatus("Ajoutez au moins un fichier audio avant de démarrer.", true);
    return;
  }

  isLoading = true;
  updateTransport();
  setStatus("Chargement et décodage des pistes…");

  try {
    const AudioContextClass =
      window.AudioContext || window.webkitAudioContext;
    if (!AudioContextClass) {
      throw new Error("Ce navigateur ne prend pas en charge la lecture audio.");
    }

    audioContext = new AudioContextClass();
    await audioContext.resume();

    const decoded = await Promise.all(
      song.tracks.map(async track => {
        try {
          const blob = await getTrackAudio(track);
          if (!blob) {
            return { track, buffer: null };
          }
          const data = await blob.arrayBuffer();
          const buffer = await audioContext.decodeAudioData(data);
          return { track, buffer };
        } catch (error) {
          return { track, buffer: null, error };
        }
      })
    );

    const loaded = decoded.filter(item => item.buffer);
    if (!loaded.length) {
      throw new Error("Aucun fichier audio n’a pu être lu.");
    }

    const maxLength = Math.max(
      ...loaded.map(item => item.buffer.length)
    );
    masterGain = audioContext.createGain();
    masterGain.connect(audioContext.destination);
    sources = [];
    gains.clear();
    analysers.clear();

    const startTime = audioContext.currentTime + 0.08;
    decoded.forEach(({ track, buffer }) => {
      if (!buffer) {
        return;
      }
      const source = audioContext.createBufferSource();
      source.buffer = padBuffer(buffer, maxLength);
      source.loop = true;

      const gain = audioContext.createGain();
      const analyser = audioContext.createAnalyser();
      analyser.fftSize = 256;
      source.connect(gain);
      gain.connect(analyser);
      analyser.connect(masterGain);

      sources.push(source);
      gains.set(track.id, gain);
      analysers.set(track.id, analyser);
      source.start(startTime);
    });

    updateAllGains();
    isPlaying = true;
    const failed = decoded.filter(item => item.error).length;
    setStatus(
      `Lecture en boucle : ${loaded.length} piste(s)${failed ? `, ${failed} piste(s) ignorée(s)` : ""}.`
    );
    animateMeters();
  } catch (error) {
    stopPlayback();
    setStatus(`Erreur : ${error.message}`, true);
  } finally {
    isLoading = false;
    updateTransport();
  }
}

function addSong() {
  stopPlayback();
  const song = createSong("Nouvelle chanson");
  library.songs.push(song);
  selectedSongId = song.id;
  saveLibrary();
  saveSelectedSong();
  renderAll();
  setStatus("Nouvelle chanson créée. Ajoutez des fichiers audio à ses pistes.");
}

function deleteSelectedSong() {
  if (library.songs.length <= 1) {
    return;
  }
  const song = getSelectedSong();
  if (!window.confirm(`Supprimer la chanson « ${song.title} » ?`)) {
    return;
  }

  stopPlayback();
  song.tracks.forEach(track => {
    deleteAudio(track.id).catch(() => {});
  });
  library.songs = library.songs.filter(item => item.id !== song.id);
  selectedSongId = library.songs[0].id;
  saveLibrary();
  saveSelectedSong();
  renderAll();
  setStatus("Chanson supprimée.");
}

function addTrack() {
  stopPlayback();
  const song = getSelectedSong();
  song.tracks.push(createTrack(`Piste ${song.tracks.length + 1}`));
  saveLibrary();
  renderTracks();
  setStatus("Piste ajoutée. Vous pouvez la renommer et lui ajouter un audio.");
}

function removeTrack(trackId) {
  const song = getSelectedSong();
  const track = song.tracks.find(item => item.id === trackId);
  if (!track || !window.confirm(`Supprimer la piste « ${track.name} » ?`)) {
    return;
  }

  stopPlayback();
  song.tracks = song.tracks.filter(item => item.id !== trackId);
  deleteAudio(trackId).catch(() => {});
  saveLibrary();
  renderTracks();
  setStatus("Piste supprimée.");
}

async function handleAudioFile(track, file) {
  const validExtension = /\.(mp3|wav|ogg|m4a|aac|flac)$/i.test(file.name);
  if (!file.type.startsWith("audio/") && !validExtension) {
    setStatus("Choisissez un fichier audio valide.", true);
    return;
  }

  stopPlayback();
  setStatus(`Enregistrement de ${file.name}…`);
  try {
    await putAudio(track.id, file);
    track.audioName = file.name;
    saveLibrary();
    renderTracks();
    setStatus(`${file.name} est prêt pour la piste « ${track.name} ».`);
  } catch (error) {
    setStatus(`Impossible d’enregistrer l’audio : ${error.message}`, true);
  }
}

function handleTrackClick(event) {
  const button = event.target.closest("button[data-action]");
  if (!button) {
    return;
  }
  const card = button.closest("[data-track-id]");
  if (!card) {
    return;
  }
  const track = getTrack(card.dataset.trackId);
  if (!track) {
    return;
  }

  if (button.dataset.action === "remove") {
    removeTrack(track.id);
    return;
  }
  if (button.dataset.action === "mute") {
    track.muted = !track.muted;
  }
  if (button.dataset.action === "solo") {
    track.solo = !track.solo;
  }

  saveLibrary();
  updateAllGains();
  renderTracks();
}

function handleTrackInput(event) {
  const card = event.target.closest("[data-track-id]");
  if (!card) {
    return;
  }
  const track = getTrack(card.dataset.trackId);
  if (!track) {
    return;
  }

  if (event.target.classList.contains("track-name")) {
    track.name = event.target.value;
    saveLibrary();
  }
  if (event.target.classList.contains("volume-input")) {
    track.volume = clamp(Number(event.target.value), 0, 1);
    saveLibrary();
    updateGain(track);
  }
}

async function handleTrackChange(event) {
  if (!event.target.classList.contains("audio-input")) {
    return;
  }
  const card = event.target.closest("[data-track-id]");
  if (!card) {
    return;
  }
  const track = getTrack(card.dataset.trackId);
  const file = event.target.files && event.target.files[0];
  if (track && file) {
    await handleAudioFile(track, file);
  }
}

function bindEvents() {
  elements.songSelect.addEventListener("change", event => {
    stopPlayback();
    selectedSongId = event.target.value;
    saveSelectedSong();
    renderAll();
    setStatus("Chanson sélectionnée.");
  });

  elements.newSongButton.addEventListener("click", addSong);
  elements.deleteSongButton.addEventListener("click", deleteSelectedSong);
  elements.addTrackButton.addEventListener("click", addTrack);
  elements.playButton.addEventListener("click", startPlayback);
  elements.stopButton.addEventListener("click", () => {
    stopPlayback();
    setStatus("Lecture arrêtée. Les fichiers restent disponibles.");
  });

  elements.songTitle.addEventListener("input", event => {
    getSelectedSong().title = event.target.value;
    saveLibrary();
    renderSongPicker();
  });

  elements.trackList.addEventListener("click", handleTrackClick);
  elements.trackList.addEventListener("input", handleTrackInput);
  elements.trackList.addEventListener("change", handleTrackChange);
  window.addEventListener("pagehide", stopPlayback);
}

async function init() {
  bindEvents();
  await loadLibrary();
  renderAll();
  setStatus("Sélectionnez une chanson et ajoutez des fichiers audio pour commencer.");
}

init().catch(error => {
  setStatus(`Impossible de charger l’application : ${error.message}`, true);
});
