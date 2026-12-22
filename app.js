const elements = {
  songSelect: document.getElementById("songSelect"),
  playButton: document.getElementById("playButton"),
  stopButton: document.getElementById("stopButton"),
  status: document.getElementById("status"),
  trackList: document.getElementById("trackList")
};

const meterElements = new Map();
let songs = [];
let selectedSongId = null;
let audioContext = null;
let masterGain = null;
let sources = [];
let gains = new Map();
let analysers = new Map();
let fallbackAudio = [];
let fallbackMaster = null;
let fallbackMasterPreviousTime = 0;
const fallbackPreload = new Map();
let meterFrame = null;
let isPlaying = false;
let isLoading = false;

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

function normalizeVolume(value) {
  const number = Number(value);
  const valid = Number.isFinite(number) ? number : 1;
  return Math.min(1, Math.max(0, valid));
}

function getSelectedSong() {
  return (
    songs.find(song => String(song.id) === String(selectedSongId)) ||
    songs[0] ||
    null
  );
}

function getTrack(trackId) {
  const song = getSelectedSong();
  if (!song) {
    return null;
  }
  return song.tracks.find(track => String(track.id) === String(trackId)) || null;
}

async function loadLibrary() {
  const response = await fetch("api/songs.php", { cache: "no-store" });
  if (!response.ok) {
    throw new Error("La bibliothèque est indisponible.");
  }

  const data = await response.json();
  if (!data || !Array.isArray(data.songs)) {
    throw new Error("La bibliothèque est invalide.");
  }

  const previousSelection = selectedSongId;
  songs = data.songs.map(song => ({
    id: String(song.id),
    title: String(song.title || "Sans titre"),
    tracks: Array.isArray(song.tracks)
      ? song.tracks.map(track => ({
          id: String(track.id),
          name: String(track.name || "Piste"),
          src: typeof track.src === "string" ? track.src : "",
          volume: normalizeVolume(track.volume),
          instrumentId:
            track.instrument_id !== null && track.instrument_id !== undefined
              ? String(track.instrument_id)
              : null,
          instrumentName: String(track.instrument_name || track.name || "Piste"),
          instrumentImage:
            typeof track.instrument_image === "string" ? track.instrument_image : ""
        }))
      : []
  }));

  selectedSongId = songs.some(song => song.id === String(previousSelection))
    ? String(previousSelection)
    : songs[0]?.id || null;
}

function setStatus(message, isError = false) {
  elements.status.textContent = message;
  elements.status.classList.toggle("error", isError);
  const transport = elements.status.closest(".transport");
  if (transport) {
    transport.hidden = message === "";
  }
}

function updateTransport() {
  elements.playButton.disabled = isLoading || isPlaying || songs.length === 0;
  elements.stopButton.disabled = !isPlaying;
  elements.playButton.textContent = isLoading
    ? "Chargement…"
    : isPlaying
      ? "En lecture"
      : "Démarrer";
}

function renderSongPicker() {
  if (!songs.length) {
    elements.songSelect.innerHTML = "<option>Aucune chanson</option>";
    elements.songSelect.disabled = true;
    return;
  }

  elements.songSelect.disabled = false;
  elements.songSelect.innerHTML = songs
    .map(
      song =>
        `<option value="${escapeHtml(song.id)}">${escapeHtml(song.title)}</option>`
    )
    .join("");
  elements.songSelect.value = selectedSongId;
}

function trackCardTemplate(track) {
  const hasAudio = Boolean(track.src);
  const instrumentImage = track.instrumentImage
    ? `<img class="track-instrument-image" src="${escapeHtml(track.instrumentImage)}" alt="${escapeHtml(track.name)}" loading="lazy">`
    : "";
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
      <div class="track-identity">
        ${instrumentImage}
        <h3 class="track-title">${escapeHtml(track.name)}</h3>
      </div>
      <div class="track-actions">
        <button class="button small ${track.muted ? "active" : ""}" type="button" data-action="mute" aria-pressed="${track.muted}">${track.muted ? "Son coupé" : "Mute"}</button>
        <button class="button small ${track.solo ? "active" : ""}" type="button" data-action="solo" aria-pressed="${track.solo}">Solo</button>
      </div>
      <label class="volume-label">
        Volume
        <input class="volume-input" type="range" min="0" max="1" step="0.01" value="${track.volume}">
      </label>
      <div class="meter" aria-hidden="true"><span class="meter-fill"></span></div>
    </article>
  `;
}

function renderTracks() {
  const song = getSelectedSong();
  meterElements.clear();

  if (!song || song.tracks.length === 0) {
    elements.trackList.innerHTML =
      '<p class="empty-state">Aucune piste disponible pour cette chanson.</p>';
    return;
  }

  elements.trackList.innerHTML = song.tracks
    .map(track => trackCardTemplate({ muted: false, solo: false, ...track }))
    .join("");

  const cards = new Map(
    Array.from(elements.trackList.querySelectorAll(".track-card")).map(card => [
      card.dataset.trackId,
      card
    ])
  );

  song.tracks.forEach(track => {
    const card = cards.get(String(track.id));
    if (card) {
      meterElements.set(String(track.id), card.querySelector(".meter-fill"));
    }
  });
}

function renderAll() {
  renderSongPicker();
  renderTracks();
  updateTransport();
  preloadFallbackAudio(getSelectedSong());
}

function updateGain(track) {
  const song = getSelectedSong();
  if (!song) {
    return;
  }

  const soloActive = song.tracks.some(item => item.solo);
  const audible = !track.muted && (!soloActive || track.solo);
  const fallback = fallbackAudio.find(
    item => String(item.track.id) === String(track.id)
  );
  if (fallback) {
    fallback.audio.volume = audible ? track.volume : 0;
  }

  const gain = gains.get(String(track.id));
  if (!gain || !audioContext) {
    return;
  }

  gain.gain.setTargetAtTime(
    audible ? track.volume : 0,
    audioContext.currentTime,
    0.02
  );
}

function updateAllGains() {
  const song = getSelectedSong();
  if (song) {
    song.tracks.forEach(updateGain);
  }
}

function resetMeters() {
  meterElements.forEach(fill => {
    fill.style.width = "0%";
  });
}

function selectFallbackMaster() {
  fallbackMaster = fallbackAudio.reduce((selected, item) => {
    if (!selected) {
      return item;
    }
    const duration = item.audio.duration;
    const selectedDuration = selected.audio.duration;
    if (
      Number.isFinite(duration) &&
      (!Number.isFinite(selectedDuration) || duration > selectedDuration)
    ) {
      return item;
    }
    return selected;
  }, null) || fallbackAudio[0] || null;
  fallbackMasterPreviousTime = fallbackMaster
    ? fallbackMaster.audio.currentTime
    : 0;
}

function preloadFallbackAudio(song) {
  if (!song) {
    return;
  }

  song.tracks.filter(track => track.src).forEach(track => {
    const key = String(track.id);
    if (!fallbackPreload.has(key)) {
      const audio = new Audio(track.src);
      audio.preload = "auto";
      audio.load();
      fallbackPreload.set(key, audio);
    }
  });
}

function handleFallbackMasterTimeUpdate() {
  if (!fallbackMaster) {
    return;
  }

  const currentTime = fallbackMaster.audio.currentTime;
  if (currentTime < fallbackMasterPreviousTime) {
    fallbackAudio.forEach(({ audio }) => {
      if (audio !== fallbackMaster.audio) {
        try {
          audio.currentTime = 0;
        } catch {}
      }
    });
  }
  fallbackMasterPreviousTime = currentTime;
}

function stopPlayback() {
  isPlaying = false;
  fallbackMaster = null;
  fallbackMasterPreviousTime = 0;
  fallbackAudio.forEach(({ audio }) => {
    audio.pause();
    try {
      audio.currentTime = 0;
    } catch {}
  });
  fallbackAudio = [];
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
    try {
      const closing = audioContext.close();
      if (closing && typeof closing.catch === "function") {
        closing.catch(() => {});
      }
    } catch {}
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

function blobToArrayBuffer(blob) {
  if (typeof blob.arrayBuffer === "function") {
    return blob.arrayBuffer();
  }

  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = () =>
      reject(reader.error || new Error("Impossible de lire le fichier audio."));
    reader.readAsArrayBuffer(blob);
  });
}

function decodeAudioData(context, data) {
  try {
    const result = context.decodeAudioData(data);
    if (result && typeof result.then === "function") {
      return result;
    }
  } catch {}

  return new Promise((resolve, reject) => {
    try {
      context.decodeAudioData(data, resolve, reject);
    } catch (error) {
      reject(error);
    }
  });
}

function startFallbackPlayback(song) {
  stopPlayback();
  const soloActive = song.tracks.some(track => track.solo);
  fallbackAudio = song.tracks
    .filter(track => track.src)
    .map(track => {
      const audio = fallbackPreload.get(String(track.id)) || new Audio(track.src);
      const audible = !track.muted && (!soloActive || track.solo);
      audio.loop = true;
      audio.preload = "auto";
      audio.volume = audible ? track.volume : 0;
      audio.onloadedmetadata = selectFallbackMaster;
      audio.ontimeupdate = () => {
        if (fallbackMaster && fallbackMaster.audio === audio) {
          handleFallbackMasterTimeUpdate();
        }
      };
      return { track, audio };
    });
  selectFallbackMaster();

  try {
    setStatus(`Chargement HTMLAudio — ${getBrowserInfo()}…`);
    const playPromises = fallbackAudio.map(({ audio }) => audio.play());
    isPlaying = true;
    updateAllGains();
    updateTransport();
    return Promise.all(playPromises)
      .then(() => {
        if (!isPlaying) {
          return;
        }
        fallbackAudio.forEach(({ audio }) => {
          try {
            audio.currentTime = 0;
          } catch {}
        });
        selectFallbackMaster();
        setStatus(
          `HTMLAudio — ${getBrowserInfo()} — lecture en boucle : ${fallbackAudio.length} piste(s)`
        );
      })
      .catch(error => {
        if (!isPlaying) {
          return;
        }
        stopPlayback();
        setStatus(`Erreur HTMLAudio — ${getBrowserInfo()} : ${error.message}`, true);
      });
  } catch (error) {
    stopPlayback();
    setStatus(`Erreur HTMLAudio — ${getBrowserInfo()} : ${error.message}`, true);
    return Promise.resolve();
  }
}

function isIOSDevice() {
  const userAgent = navigator.userAgent || "";
  return (
    /iPhone|iPad|iPod/.test(userAgent) ||
    (navigator.maxTouchPoints > 0 && /Macintosh/.test(userAgent))
  );
}

function isFirefoxIOS() {
  return /Firefox|FxiOS/i.test(navigator.userAgent || "") && isIOSDevice();
}

function getBrowserInfo() {
  const userAgent = navigator.userAgent || "";
  const patterns = [
    [/FxiOS\/([\d.]+)/i, "Firefox iOS"],
    [/Firefox\/([\d.]+)/i, "Firefox"],
    [/CriOS\/([\d.]+)/i, "Chrome iOS"],
    [/Edg\/([\d.]+)/i, "Edge"],
    [/Chrome\/([\d.]+)/i, "Chrome"],
    [/Version\/([\d.]+).*Safari/i, "Safari"]
  ];
  let name = "Navigateur inconnu";
  let version = "inconnue";

  for (const [pattern, label] of patterns) {
    const match = userAgent.match(pattern);
    if (match) {
      name = label;
      version = match[1];
      break;
    }
  }

  if (isFirefoxIOS()) {
    name = "Firefox iOS";
  } else if (isIOSDevice() && name === "Safari") {
    name = "Safari iOS";
  }

  return version === "inconnue" ? name : `${name} ${version}`;
}

async function startPlayback() {
  if (isLoading || isPlaying) {
    return;
  }

  const song = getSelectedSong();
  if (!song) {
    setStatus("Aucune chanson disponible.", true);
    return;
  }

  const tracksWithAudio = song.tracks.filter(track => track.src);
  if (!tracksWithAudio.length) {
    setStatus("Cette chanson ne contient aucun fichier audio.", true);
    return;
  }

  const AudioContextClass = window.AudioContext || window.webkitAudioContext;
  if (isFirefoxIOS() || !AudioContextClass) {
    return startFallbackPlayback(song);
  }

  isLoading = true;
  updateTransport();
  setStatus(`Chargement Web Audio — ${getBrowserInfo()}…`);

  try {
    audioContext = new AudioContextClass();
    if (typeof audioContext.resume === "function") {
      await audioContext.resume();
    }

    const decoded = await Promise.all(
      song.tracks.map(async track => {
        if (!track.src) {
          return { track, buffer: null };
        }

        try {
          const response = await fetch(track.src);
          if (!response.ok) {
            throw new Error("Fichier audio introuvable.");
          }
          const blob = await response.blob();
          const data = await blobToArrayBuffer(blob);
          const buffer = await decodeAudioData(audioContext, data);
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

    const maxLength = Math.max(...loaded.map(item => item.buffer.length));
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
      gains.set(String(track.id), gain);
      analysers.set(String(track.id), analyser);
      source.start(startTime);
    });

    updateAllGains();
    isPlaying = true;
    const failed = decoded.filter(item => item.error).length;
    setStatus(
      `Web Audio — ${getBrowserInfo()} — lecture en boucle : ${loaded.length} piste(s)${failed ? `, ${failed} piste(s) ignorée(s)` : ""}.`
    );
    animateMeters();
  } catch (error) {
    stopPlayback();
    setStatus(`Erreur Web Audio — ${getBrowserInfo()} : ${error.message}`, true);
  } finally {
    isLoading = false;
    updateTransport();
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

  if (button.dataset.action === "mute") {
    track.muted = !track.muted;
  }
  if (button.dataset.action === "solo") {
    track.solo = !track.solo;
  }

  updateAllGains();
  renderTracks();
}

function handleTrackInput(event) {
  if (!event.target.classList.contains("volume-input")) {
    return;
  }
  const card = event.target.closest("[data-track-id]");
  if (!card) {
    return;
  }
  const track = getTrack(card.dataset.trackId);
  if (!track) {
    return;
  }

  track.volume = normalizeVolume(event.target.value);
  updateGain(track);
}

function bindEvents() {
  elements.songSelect.addEventListener("change", event => {
    stopPlayback();
    selectedSongId = event.target.value;
    renderAll();
    setStatus("");
  });

  elements.playButton.addEventListener("click", startPlayback);
  elements.stopButton.addEventListener("click", () => {
    stopPlayback();
    setStatus("");
  });
  elements.trackList.addEventListener("click", handleTrackClick);
  elements.trackList.addEventListener("input", handleTrackInput);
  window.addEventListener("pagehide", stopPlayback);
}

async function init() {
  bindEvents();
  await loadLibrary();
  renderAll();
  setStatus(
    songs.length
      ? ""
      : "Aucune chanson disponible pour le moment."
  );
}

init().catch(error => {
  setStatus(`Impossible de charger l’application : ${error.message}`, true);
});
