// Video „Shromáždění“: hlas (Piper), snímky (snimky.js) a scéna (scena.html) → MP4, WebM, plakát a titulky.
//
//   node tools/video/sestavit.js <složka se snímky> <složka pro výstup>
//
// Potřebuje Playwright, ffmpeg a hlas – jeden z:
//   GOOGLE_TTS_VOICE=cs-CZ-Chirp3-HD-…  Google Cloud Text-to-Speech (klíč X-Goog-Api-Key doplní síťové nastavení
//                                         prostředí – nikdy ho nepište sem ani do příkazu; GOOGLE_TTS_RATE = tempo, výchozí 1.1)
//   PIPER_VOICE=…/cs_CZ-jirka-medium.onnx  Piper (pip install piper-tts), zdarma a offline, zní strojově
//   POZADI=#ffffff                         barva plochy videa (výchozí světle šedá #f5f5f7). Video má splývat se stránkou, na které je:
//                                          založení webu je na bílém úvodu (POZADI=#ffffff), ostatní na šedých oddílech.
//   TICHE=1                                bez hlasu: komentář velkým písmem ve scéně, ve výchozím stavu úplně bez zvuku (od 12/2026; HUDBA=1 = s hudbou do rytmu, hudba.py)
// Věty komentáře jsou v komentar.txt (jedna věta = jedna scéna).
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const SHOTS = path.resolve(process.argv[2] || '');
const OUT = path.resolve(process.argv[3] || '');
// Které video: bez 3. argumentu Shromáždění (scena.html, komentar.txt), jinak scena-<název>.html a komentar-<název>.txt.
const NAME = /^[a-z-]+$/.test(process.argv[4] || '') ? process.argv[4] : 'shromazdeni';
const FILE = (base, ext) => path.join(__dirname, NAME === 'shromazdeni' ? `${base}.${ext}` : `${base}-${NAME}.${ext}`);
const VOICE = process.env.PIPER_VOICE;
const GVOICE = process.env.GOOGLE_TTS_VOICE;
const SILENT = !VOICE && !GVOICE && process.env.TICHE === '1';
const FPS = 30;
if (!fs.existsSync(path.join(SHOTS, 'fakta.json')) || !process.argv[3] || !(VOICE || GVOICE || SILENT)) {
  console.error('Použití: GOOGLE_TTS_VOICE=cs-CZ-… | PIPER_VOICE=…/cs_CZ-jirka-medium.onnx | TICHE=1 node tools/video/sestavit.js <snímky> <výstup> [název]'); process.exit(1);
}
fs.mkdirSync(OUT, { recursive: true });
const WORK = fs.mkdtempSync(path.join(os.tmpdir(), 'svj-video-sestava-'));
const lines = fs.readFileSync(FILE('komentar', 'txt'), 'utf8').split('\n').map((l) => l.trim()).filter(Boolean);
const dur = (f) => Number(execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', f]).toString().trim());

// Google TTS přes curl (respektuje proxy prostředí, které doplní klíč); výsledek je WAV (LINEAR16).
function speakGoogle(text, wav) {
  const body = JSON.stringify({ input: { text }, voice: { languageCode: 'cs-CZ', name: GVOICE },
    audioConfig: { audioEncoding: 'LINEAR16', sampleRateHertz: 48000, speakingRate: Number(process.env.GOOGLE_TTS_RATE || 1.1) } });
  const out = execFileSync('curl', ['-sS', '--fail-with-body', '-X', 'POST', 'https://texttospeech.googleapis.com/v1/text:synthesize',
    '-H', 'Content-Type: application/json', '-H', 'X-Goog-Api-Key: doplni-prostredi', '--data-binary', '@-'], { input: body, maxBuffer: 64 << 20 }).toString();
  const audio = JSON.parse(out).audioContent;
  if (!audio) throw new Error('Google TTS nevrátil zvuk: ' + out.slice(0, 300));
  fs.writeFileSync(wav, Buffer.from(audio, 'base64'));
}

// 1) Hlas: věta po větě, ať víme, jak dlouho která scéna trvá.
const LEAD = 0.35, TAIL = 0.45;   // ticho před větou (přechod scény) a po ní
const timeline = []; let t = 0;
const parts = [];
// Bez hlasu: komentář je velkým písmem ve scéně (scena.html, window.SILENT); scény mají pevnou délku na přečtení.
const SILENT_SCENE = [4, 6, 6, 6, 4];   // celé takty hudby (120 BPM = 2 s na takt)
if (SILENT) lines.forEach((line, i) => {
  const len = SILENT_SCENE[i] || 4.5;
  timeline.push({ start: t, end: t + len, voice: t, text: line, d: len });
  t += len;
});
if (!SILENT) lines.forEach((line, i) => {
  const wav = path.join(WORK, `v${i + 1}.wav`);
  if (GVOICE) speakGoogle(line, wav);
  else execFileSync('python3', ['-m', 'piper', '-m', VOICE, '--length-scale', '0.8', '--sentence-silence', '0.12', '-f', wav], { input: line });
  const d = dur(wav);
  const extra = i === lines.length - 1 ? 1.2 : 0;   // na konci chvíli zůstane adresa
  timeline.push({ start: t, end: t + LEAD + d + TAIL + extra, voice: t + LEAD, text: line, d });
  parts.push({ wav, at: t + LEAD });
  t += LEAD + d + TAIL + extra;
});
const TOTAL = t;

// 2) Zvuk: věty na svá místa, mírně zesílené a srovnané (loudnorm), mono 48 kHz → AAC/Opus.
const filter = parts.map((p, i) => `[${i}:a]aresample=48000,adelay=${Math.round(p.at * 1000)}|${Math.round(p.at * 1000)}[a${i}]`).join(';')
  + ';' + parts.map((_, i) => `[a${i}]`).join('') + `amix=inputs=${parts.length}:normalize=0,apad,atrim=0:${TOTAL.toFixed(3)},loudnorm=I=-16:TP=-1.5:LRA=11[out]`;
const audio = path.join(WORK, 'hlas.wav');
if (!SILENT) execFileSync('ffmpeg', ['-y', '-v', 'error', ...parts.flatMap((p) => ['-i', p.wav]), '-filter_complex', filter, '-map', '[out]', '-ac', '1', '-ar', '48000', audio]);

// 3) Obraz: scéna snímek po snímku.
(async () => {
  const b = await chromium.launch();
  const page = await b.newPage({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1 });
  await page.goto('file://' + FILE('scena', 'html'));
  await page.evaluate(([tl, facts, shots, silent]) => { window.TIMELINE = tl; window.FACTS = facts; window.SHOTS = 'file://' + shots; window.SILENT = silent; }, [timeline, JSON.parse(fs.readFileSync(path.join(SHOTS, 'fakta.json'), 'utf8')), SHOTS, SILENT]);
  if (/^#[0-9a-f]{6}$/i.test(process.env.POZADI || '')) await page.addStyleTag({ content: `:root { --bg: ${process.env.POZADI}; }` });
  await page.evaluate(() => document.fonts.ready);
  const frames = Math.ceil(TOTAL * FPS);
  for (let f = 0; f < frames; f++) {
    await page.evaluate((tt) => window.render(tt), f / FPS);
    await page.evaluate(() => Promise.all([...document.images].filter((i) => i.src).map((i) => (i.complete ? null : new Promise((r) => { i.onload = i.onerror = r; })))));
    await page.screenshot({ path: path.join(WORK, `f${String(f).padStart(5, '0')}.jpg`), type: 'jpeg', quality: 92 });
  }
  // Hudba (tichá verze): vlastní skladba, akcenty přesně v okamžicích, kdy naskočí slovo nebo karta.
  if (SILENT && process.env.HUDBA === '1') {
    const cues = await page.evaluate(() => window.CUES);
    fs.writeFileSync(path.join(WORK, 'cues.json'), JSON.stringify(cues));
    execFileSync('python3', ['-I', path.join(__dirname, 'hudba.py'), path.join(WORK, 'hudba.wav'), TOTAL.toFixed(3), timeline.map((x) => x.start).join(','), path.join(WORK, 'cues.json')]);
    execFileSync('ffmpeg', ['-y', '-v', 'error', '-i', path.join(WORK, 'hudba.wav'), '-af', 'loudnorm=I=-18:TP=-1.5:LRA=11', '-ar', '48000', audio]);
  }
  const music = SILENT && process.env.HUDBA === '1';
  // Plakát (než se video načte): závěr scény s prezencí – je vidět, o čem video je.
  await page.evaluate((tt) => window.render(tt), timeline[1].end - .3);
  await page.screenshot({ path: path.join(OUT, NAME + '.jpg'), type: 'jpeg', quality: 82 });
  await b.close();

  const inFrames = ['-framerate', String(FPS), '-i', path.join(WORK, 'f%05d.jpg')];
  const mute = SILENT && !music;
  const aIn = mute ? [] : ['-i', audio];
  execFileSync('ffmpeg', ['-y', '-v', 'error', ...inFrames, ...aIn, '-c:v', 'libx264', '-preset', 'slow', '-crf', '23', '-pix_fmt', 'yuv420p', '-movflags', '+faststart',
    ...(mute ? ['-an'] : ['-c:a', 'aac', '-b:a', '128k', '-shortest']), path.join(OUT, NAME + '.mp4')]);
  execFileSync('ffmpeg', ['-y', '-v', 'error', ...inFrames, ...aIn, '-c:v', 'libvpx-vp9', '-b:v', '0', '-crf', '38', '-row-mt', '1', '-deadline', 'good', '-cpu-used', '4',
    ...(mute ? ['-an'] : ['-c:a', 'libopus', '-b:a', '96k', '-shortest']), path.join(OUT, NAME + '.webm')]);
  // Údaje pro web (app/views/platform/_video.php): má video zvuk a jak je dlouhé.
  fs.writeFileSync(path.join(OUT, NAME + '.json'), JSON.stringify({ zvuk: !mute, hlas: !SILENT, delka: Math.round(TOTAL) }) + '\n');
  // Titulky (pro zvuk vypnutý i pro neslyšící).
  const ts = (s) => new Date(Math.max(0, s) * 1000).toISOString().slice(11, 23);
  if (SILENT) fs.rmSync(path.join(OUT, NAME + '.vtt'), { force: true });   // titulky jsou přímo v obraze
  else fs.writeFileSync(path.join(OUT, NAME + '.vtt'), 'WEBVTT\n\n' + timeline.map((x) => `${ts(x.voice)} --> ${ts(x.voice + x.d + .2)}\n${x.text}`).join('\n\n') + '\n');
  fs.rmSync(WORK, { recursive: true, force: true });
  console.log(`Hotovo: ${OUT} (${TOTAL.toFixed(1)} s)`);
})();
