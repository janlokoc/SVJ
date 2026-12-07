# Hudba k videu „Shromáždění“: vlastní skladba syntetizovaná z ničeho (bez cizích nahrávek a licencí).
#
#   python3 tools/video/hudba.py <výstup.wav> <délka v s> <začátky scén oddělené čárkou> [cues.json]
#
# cues.json = {čas: druh} z scena.html: „w“ = naskočilo slovo (zazní tón melodie), „tik“ = další snímek,
# „pop“ = vyskočila karta, „big“ = vrchol scény (usnášeníschopné, výsledek, adresa).
#
# 120 BPM, takt = 2 s; scény by měly začínat na celém taktu (sestavit.js to v tiché verzi tak nastaví).
# Stavba: úvod jen plocha a arpeggio, se scénou 2 nastoupí buben, se scénou 3 basa a tlesknutí,
# poslední scéna bez bicích, závěrečný akord dozní. Před každou novou scénou krátký „nádech“ (šum).
import json
import sys
import wave

import numpy as np

SR = 48000
out_path, total, starts = sys.argv[1], float(sys.argv[2]), [float(x) for x in sys.argv[3].split(',')]
cues = {float(k): v for k, v in json.load(open(sys.argv[4], encoding='utf-8')).items()} if len(sys.argv) > 4 else {}
N = int(round(total * SR))
L = np.zeros(N)
R = np.zeros(N)
BEAT = 0.5
BAR = 2.0
rng = np.random.default_rng(7)   # pevné semínko: stejný výsledek při každém sestavení


def hz(m):
    return 440.0 * 2 ** ((m - 69) / 12)


def add(buf, at, sig, gain=1.0):
    i = int(round(at * SR))
    if i >= N:
        return
    sig = sig[: N - i]
    buf[i:i + len(sig)] += sig * gain


def both(at, sig, gain=1.0, pan=0.0):
    add(L, at, sig, gain * (1 - pan) ** .5 if pan > 0 else gain)
    add(R, at, sig, gain * (1 + pan) ** .5 if pan < 0 else gain)


def env(n, a, r):
    e = np.ones(n)
    na, nr = int(a * SR), int(r * SR)
    e[:na] = np.linspace(0, 1, na)
    if nr:
        e[-nr:] *= np.linspace(1, 0, nr)
    return e


# Akordy (C dur): C – G/B – Am – F, opakovaně.
CHORDS = [[60, 64, 67, 72], [59, 62, 67, 71], [57, 60, 64, 69], [57, 60, 65, 69]]
ROOTS = [36, 43, 45, 41]
scene = lambda t: max(i for i, s in enumerate(starts) if t >= s - 1e-6)
last = len(starts) - 1


def pad(notes, dur, detune):
    t = np.arange(int(dur * SR)) / SR
    s = np.zeros_like(t)
    for m in notes:
        f = hz(m) * detune
        for k in range(1, 7):
            s += np.sin(2 * np.pi * f * k * t + k) / k ** 1.6
    return s * env(len(t), .25, .35) / len(notes)


def pluck(m, dur=0.6):
    t = np.arange(int(dur * SR)) / SR
    f = hz(m)
    s = sum(np.sin(2 * np.pi * f * k * t) * np.exp(-t * (5 + 4 * k)) / k for k in range(1, 6))
    return s * env(len(t), .003, .05)


def kick():
    t = np.arange(int(.35 * SR)) / SR
    f = 45 + 85 * np.exp(-t * 28)
    return np.sin(2 * np.pi * np.cumsum(f) / SR) * np.exp(-t * 9)


def noise(dur):
    return rng.standard_normal(int(dur * SR))


def hat():
    n = noise(.06)
    n = np.diff(n, prepend=0)           # zvýrazní výšky
    return n * np.exp(-np.arange(len(n)) / SR * 110) * .22


def clap():
    n = np.diff(noise(.18), prepend=0)
    t = np.arange(len(n)) / SR
    e = np.exp(-t * 22) + .6 * np.exp(-np.maximum(t - .012, 0) * 40) * (t > .012) + .5 * np.exp(-np.maximum(t - .024, 0) * 40) * (t > .024)
    return n * e * .35


def riser(dur=.5):
    n = np.diff(noise(dur), prepend=0)
    return n * np.linspace(0, 1, len(n)) ** 3 * .12


bars = int(np.ceil(total / BAR))
for b in range(bars):
    at = b * BAR
    sc = scene(at)
    c = b % 4
    ch = CHORDS[c]
    final = sc == last and at + BAR >= total - 1e-6
    # Plocha (lehce rozladěná mezi levým a pravým kanálem = šířka).
    dur = min(BAR + .4, total - at) if not final else total - at
    add(L, at, pad([m - 12 for m in ch], dur, 1.0), .22)
    add(R, at, pad([m - 12 for m in ch], dur, 1.003), .22)
    if final:
        continue
    # Arpeggio osminami.
    order = [0, 1, 2, 3, 2, 1, 2, 3] if sc < 2 else [0, 2, 1, 3, 0, 2, 3, 2]
    for i, k in enumerate(order):
        t0 = at + i * BEAT / 2
        both(t0, pluck(ch[k] + 12), .16 if i % 2 == 0 else .11, pan=.35 if i % 2 else -.35)
    if sc >= 1 and sc < last:
        for q in range(4):
            t0 = at + q * BEAT
            both(t0, kick(), .55)
            both(t0 + BEAT / 2, hat(), .5)
            if sc >= 2:
                # Basa: kořen akordu, osminy s „dýcháním“ za bubnem.
                t = np.arange(int(.24 * SR)) / SR
                f = hz(ROOTS[c])
                bs = (np.sin(2 * np.pi * f * t) + .35 * np.sin(4 * np.pi * f * t)) * env(len(t), .02, .08)
                both(t0 + .03, bs, .30)
                both(t0 + BEAT / 2 + .03, bs, .22)
                if q % 2 == 1:
                    both(t0, clap(), .9)
# Akcenty do rytmu textu: každé slovo = tón melodie (stoupá po tónech akordu), karta = zvonek, vrchol = úder.
def bell(m, dur=1.2):
    t = np.arange(int(dur * SR)) / SR
    f = hz(m)
    s = np.sin(2 * np.pi * f * t) * np.exp(-t * 3) + .5 * np.sin(2 * np.pi * f * 2.76 * t) * np.exp(-t * 6) + .25 * np.sin(2 * np.pi * f * 5.4 * t) * np.exp(-t * 10)
    return s * env(len(t), .002, .1)


def tik():
    t = np.arange(int(.08 * SR)) / SR
    return np.sin(2 * np.pi * 1250 * t) * np.exp(-t * 60)


step, prev = 0, -9.0
for at in sorted(cues):
    kind = cues[at]
    ch = CHORDS[int(at // BAR) % 4]
    if kind == 'w':
        step = step + 1 if at - prev < .3 else 0      # nová věta začne zase od spodu
        prev = at
        tones = [ch[0], ch[1], ch[2], ch[3], ch[1] + 12, ch[2] + 12]
        both(at, pluck(tones[min(step, len(tones) - 1)] + 12, .5), .30, pan=(-.2 if step % 2 else .2))
    elif kind == 'tik':
        both(at, tik(), .18)
    elif kind == 'pop':
        both(at, bell(ch[2] + 24), .20)
    elif kind == 'big':
        both(at, bell(ch[0] + 24, 1.8), .26)
        both(at, bell(ch[2] + 12, 1.8), .16)
        both(at, kick(), .7)

# Nádech před každou novou scénou a jemný „dopad“ na jejím začátku.
for s in starts[1:]:
    both(s - .5, riser(.5), 1.0)
# Závěr: akord dozní, konec ztišit (video se na webu opakuje dokola).
tail = int(1.2 * SR)
fade = np.linspace(1, 0, tail) ** 1.5
L[-tail:] *= fade
R[-tail:] *= fade
L[: int(.05 * SR)] *= np.linspace(0, 1, int(.05 * SR))
R[: int(.05 * SR)] *= np.linspace(0, 1, int(.05 * SR))
peak = max(np.abs(L).max(), np.abs(R).max(), 1e-9)
st = (np.stack([L, R], axis=1) / peak * .89 * 32767).astype('<i2')
with wave.open(out_path, 'wb') as w:
    w.setnchannels(2)
    w.setsampwidth(2)
    w.setframerate(SR)
    w.writeframes(st.tobytes())
