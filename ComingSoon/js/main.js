/* ==========================================================================
   SEF PUBLICATIONS — COMING SOON
   Vanilla JS. No dependencies. No build step.
   ========================================================================== */

/* ─────────────────────────────────────────────────────────────────────────
   CONFIGURATION — edit these values, nothing else.
   ───────────────────────────────────────────────────────────────────────── */
const CONFIG = {
  brandName: "SEF Publications",          // shown in the footer copyright
  launchDate: "2026-12-31T00:00:00",      // local time — ISO format
  notificationEnabled: true,              // false hides the email capture entirely
  formEndpoint: ""                        // optional POST url (Formspree, Getform…);
                                          // leave "" to run without a backend
};
/* ───────────────────────────────────────────────────────────────────────── */


(function () {
  "use strict";

  const $  = (sel, ctx) => (ctx || document).querySelector(sel);
  const $$ = (sel, ctx) => Array.prototype.slice.call((ctx || document).querySelectorAll(sel));

  const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  const coarse       = window.matchMedia("(pointer: coarse)").matches;
  const launchDate   = new Date(CONFIG.launchDate);


  /* ── 1. CONFIG → DOM ──────────────────────────────────────────────────── */
  (function applyConfig() {
    $$("[data-brand]").forEach(el => { el.textContent = CONFIG.brandName; });
    $$("[data-year]").forEach(el => { el.textContent = String(new Date().getFullYear()); });

    if (!CONFIG.notificationEnabled) {
      const notify = $(".notify");
      if (notify) notify.remove();
    }
  })();


  /* ── 2. REVEAL ORCHESTRATION ──────────────────────────────────────────── */
  (function reveal() {
    $$("[data-d]").forEach(el => { el.style.setProperty("--d", el.dataset.d); });

    const start = () => {
      document.body.classList.remove("is-loading");
      document.body.classList.add("is-ready");
    };

    // Wait for fonts so the headline never reflows mid-reveal (no layout shift).
    const fonts = document.fonts && document.fonts.ready
      ? document.fonts.ready
      : Promise.resolve();

    const timeout = new Promise(res => setTimeout(res, 900));
    Promise.race([fonts, timeout]).then(() => requestAnimationFrame(start));
  })();


  /* ── 3. COUNTDOWN ─────────────────────────────────────────────────────── */
  (function countdown() {
    const nodes = {
      days:    $('[data-unit="days"]'),
      hours:   $('[data-unit="hours"]'),
      minutes: $('[data-unit="minutes"]'),
      seconds: $('[data-unit="seconds"]')
    };
    const label = $("#count-label");
    const sr    = $("[data-countdown-sr]");
    if (!nodes.days) return;

    const pad = n => String(n).padStart(2, "0");
    let lastSrMinute = -1;

    function tick() {
      let diff = launchDate.getTime() - Date.now();

      if (isNaN(diff)) { if (label) label.textContent = "Launch date pending"; return; }

      if (diff <= 0) {
        diff = 0;
        if (label) label.textContent = "Launch window open";
      }

      const s = Math.floor(diff / 1000);
      const d = Math.floor(s / 86400);
      const h = Math.floor((s % 86400) / 3600);
      const m = Math.floor((s % 3600) / 60);
      const sec = s % 60;

      const next = { days: pad(d), hours: pad(h), minutes: pad(m), seconds: pad(sec) };
      for (const k in next) {
        if (nodes[k] && nodes[k].textContent !== next[k]) nodes[k].textContent = next[k];
      }

      // Screen-reader summary — updated once a minute, never per second.
      if (sr && m !== lastSrMinute) {
        lastSrMinute = m;
        sr.textContent = diff === 0
          ? "The launch window is open."
          : `Launching in ${d} days, ${h} hours and ${m} minutes.`;
      }
    }

    tick();
    setInterval(tick, 1000);
  })();


  /* ── 4. ABSTRACT STRUCTURE (canvas wireframe) ─────────────────────────── */
  (function structure() {
    const canvas = $("#structure");
    const host   = $(".object");
    if (!canvas || !host) return;

    const ctx = canvas.getContext("2d", { alpha: true });
    if (!ctx) return;

    let W = 0, H = 0, dpr = 1;

    /* -- geometry: fibonacci sphere + fragmented neighbour mesh ---------- */
    // lighter geometry on phones — fewer strokes per frame
    const small = window.innerWidth < 720;
    const N   = small ? 76 : 104;
    const SEG = small ? 46 : 72;
    const pts = [];
    const golden = Math.PI * (3 - Math.sqrt(5));
    for (let i = 0; i < N; i++) {
      const y = 1 - (i / (N - 1)) * 2;
      const r = Math.sqrt(Math.max(0, 1 - y * y));
      const th = golden * i;
      pts.push([Math.cos(th) * r, y, Math.sin(th) * r]);
    }

    // connect each vertex to its 3 nearest neighbours, then drop a few edges
    // so the object reads as unfinished / under construction
    const edges = [];
    const seen = new Set();
    for (let i = 0; i < N; i++) {
      const d = [];
      for (let j = 0; j < N; j++) {
        if (i === j) continue;
        const dx = pts[i][0] - pts[j][0], dy = pts[i][1] - pts[j][1], dz = pts[i][2] - pts[j][2];
        d.push([dx * dx + dy * dy + dz * dz, j]);
      }
      d.sort((a, b) => a[0] - b[0]);
      for (let k = 0; k < 3; k++) {
        const j = d[k][1];
        const key = i < j ? i + ":" + j : j + ":" + i;
        if (seen.has(key)) continue;
        seen.add(key);
        if ((i * 7 + k * 3) % 11 === 0) continue;      // deliberate gaps
        edges.push([i, j]);
      }
    }

    /* -- three orbital rings, each on its own axis ----------------------- */
    function ring(radius, ax, ay, seg) {
      const out = [];
      const ca = Math.cos(ax), sa = Math.sin(ax);
      const cb = Math.cos(ay), sb = Math.sin(ay);
      for (let i = 0; i <= seg; i++) {
        const t = (i / seg) * Math.PI * 2;
        let x = Math.cos(t) * radius, y = 0, z = Math.sin(t) * radius;
        let y1 = y * ca - z * sa, z1 = y * sa + z * ca;   // rotate X
        let x1 = x * cb + z1 * sb, z2 = -x * sb + z1 * cb; // rotate Y
        out.push([x1, y1, z2]);
      }
      return out;
    }
    const rings = [
      ring(1.30,  0.26, 0.00, SEG),
      ring(1.48,  1.32, 0.62, SEG),
      ring(1.14, -0.72, 1.15, SEG)
    ];

    /* -- rotation state -------------------------------------------------- */
    let rotY = 0.4, rotX = -0.18;
    let tiltX = 0, tiltY = 0, curX = 0, curY = 0;
    let last = 0, raf = 0, running = false;

    function resize() {
      const rect = host.getBoundingClientRect();
      dpr = Math.min(window.devicePixelRatio || 1, 2);
      W = Math.max(1, Math.round(rect.width));
      H = Math.max(1, Math.round(rect.height));
      canvas.width  = Math.round(W * dpr);
      canvas.height = Math.round(H * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      if (reduceMotion) draw(0);
    }

    function project(p, cy, sy, cx, sx, scale) {
      // rotate Y then X, then perspective-divide
      const x1 =  p[0] * cy + p[2] * sy;
      const z1 = -p[0] * sy + p[2] * cy;
      const y2 =  p[1] * cx - z1 * sx;
      const z2 =  p[1] * sx + z1 * cx;
      const k  = 3.6 / (3.6 + z2);
      return [W / 2 + x1 * scale * k, H / 2 + y2 * scale * k, z2, k];
    }

    function draw(dt) {
      if (!reduceMotion) {
        rotY += dt * 0.00011;
        curX += (tiltX - curX) * 0.045;
        curY += (tiltY - curY) * 0.045;
      }
      const ry = rotY + curY;
      const rx = rotX + curX;

      const cy = Math.cos(ry), sy = Math.sin(ry);
      const cx = Math.cos(rx), sx = Math.sin(rx);
      const scale = Math.min(W, H) * 0.255;

      ctx.clearRect(0, 0, W, H);
      ctx.lineCap = "round";

      // rings first — they sit behind and around the core
      ctx.lineWidth = 1;
      rings.forEach((r, ri) => {
        for (let i = 0; i < r.length - 1; i++) {
          const a = project(r[i], cy, sy, cx, sx, scale);
          const b = project(r[i + 1], cy, sy, cx, sx, scale);
          const depth = (a[3] + b[3]) / 2;
          const alpha = Math.max(0, (depth - 0.72)) * 0.44;
          if (alpha <= 0.004) continue;
          ctx.strokeStyle = ri === 1
            ? "rgba(233,162,59," + (alpha * 0.65).toFixed(3) + ")"
            : "rgba(242,243,245," + alpha.toFixed(3) + ")";
          ctx.beginPath();
          ctx.moveTo(a[0], a[1]);
          ctx.lineTo(b[0], b[1]);
          ctx.stroke();
        }
      });

      // mesh
      const proj = pts.map(p => project(p, cy, sy, cx, sx, scale));
      ctx.lineWidth = 0.9;
      for (let e = 0; e < edges.length; e++) {
        const a = proj[edges[e][0]], b = proj[edges[e][1]];
        const depth = (a[3] + b[3]) / 2;
        const alpha = Math.max(0, (depth - 0.70)) * 0.62;
        if (alpha <= 0.004) continue;
        ctx.strokeStyle = e % 19 === 0
          ? "rgba(233,162,59," + (alpha * 0.8).toFixed(3) + ")"
          : "rgba(242,243,245," + alpha.toFixed(3) + ")";
        ctx.beginPath();
        ctx.moveTo(a[0], a[1]);
        ctx.lineTo(b[0], b[1]);
        ctx.stroke();
      }

      // vertices
      for (let i = 0; i < proj.length; i += 3) {
        const p = proj[i];
        const alpha = Math.max(0, (p[3] - 0.86)) * 1.5;
        if (alpha <= 0.01) continue;
        ctx.fillStyle = "rgba(242,243,245," + Math.min(alpha, 0.5).toFixed(3) + ")";
        ctx.fillRect(p[0] - 0.9, p[1] - 0.9, 1.8, 1.8);
      }
    }

    function loop(t) {
      const dt = last ? Math.min(t - last, 64) : 16;
      last = t;
      draw(dt);
      raf = requestAnimationFrame(loop);
    }

    function play() {
      if (running || reduceMotion) return;
      running = true; last = 0;
      raf = requestAnimationFrame(loop);
    }
    function pause() {
      running = false;
      cancelAnimationFrame(raf);
    }

    if ("ResizeObserver" in window) new ResizeObserver(resize).observe(host);
    else window.addEventListener("resize", resize);

    resize();
    if (reduceMotion) draw(0); else setTimeout(play, 400);

    document.addEventListener("visibilitychange", () => {
      document.hidden ? pause() : play();
    });

    // expose the tilt targets to the pointer module below
    window.__setTilt = (nx, ny) => { tiltY = nx * 0.42; tiltX = ny * 0.30; };
  })();


  /* ── 5. POINTER: grid drift, object tilt, coordinate readout ──────────── */
  (function pointer() {
    if (coarse || reduceMotion) return;

    const grid   = $(".atmos__grid");
    const coords = $("#coords");
    const cx     = coords && coords.querySelector('[data-coord="x"]');
    const cy     = coords && coords.querySelector('[data-coord="y"]');

    let px = 0, py = 0, queued = false, idle = 0;

    function apply() {
      queued = false;
      const nx = (px / window.innerWidth) * 2 - 1;   // -1 → 1
      const ny = (py / window.innerHeight) * 2 - 1;

      if (grid) {
        grid.style.setProperty("--gx", (-nx * 14).toFixed(2) + "px");
        grid.style.setProperty("--gy", (-ny * 14).toFixed(2) + "px");
      }
      if (window.__setTilt) window.__setTilt(nx, ny);

      if (coords) {
        coords.style.transform = "translate3d(" + px + "px," + py + "px,0)";
        cx.textContent = String(Math.round(px)).padStart(3, "0");
        cy.textContent = String(Math.round(py)).padStart(3, "0");
        coords.classList.add("is-on");
        clearTimeout(idle);
        idle = setTimeout(() => coords.classList.remove("is-on"), 1400);
      }
    }

    window.addEventListener("pointermove", e => {
      if (e.pointerType !== "mouse") return;
      px = e.clientX; py = e.clientY;
      if (!queued) { queued = true; requestAnimationFrame(apply); }
    }, { passive: true });

    // return the object to neutral when the cursor leaves the page
    document.addEventListener("pointerleave", () => {
      if (grid) { grid.style.setProperty("--gx", "0px"); grid.style.setProperty("--gy", "0px"); }
      if (window.__setTilt) window.__setTilt(0, 0);
      if (coords) coords.classList.remove("is-on");
    });
  })();


  /* ── 6. LIVE-SYSTEM MICRO DETAILS (decorative) ────────────────────────── */
  (function metrics() {
    if (reduceMotion) return;

    const latency = $('[data-metric="latency"]');
    const build   = $('[data-metric="build"]');
    const words   = ["building…", "compiling", "resolving", "indexing", "syncing"];
    let w = 0;

    if (latency) setInterval(() => {
      latency.textContent = String(3 + Math.floor(Math.random() * 9)).padStart(2, "0");
    }, 2600);

    if (build) setInterval(() => {
      w = (w + 1) % words.length;
      build.style.opacity = "0";
      setTimeout(() => { build.textContent = words[w]; build.style.opacity = ""; }, 320);
    }, 4200);

    if (build) build.style.transition = "opacity .4s cubic-bezier(.16,1,.3,1)";
  })();


  /* ── 7. EMAIL NOTIFICATION ────────────────────────────────────────────── */
  (function notify() {
    const form  = $("#notify-form");
    const input = $("#email");
    const msg   = $("#notify-msg");
    if (!form || !input || !msg) return;

    const valid = v => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);

    function say(text, isError) {
      msg.textContent = text;
      msg.classList.toggle("is-err", !!isError);
      msg.classList.add("is-on");
    }

    form.addEventListener("submit", async e => {
      e.preventDefault();
      const value = input.value.trim();

      if (!valid(value)) {
        say("Enter a valid email address", true);
        input.focus();
        return;
      }

      form.setAttribute("aria-busy", "true");

      if (CONFIG.formEndpoint) {
        try {
          const res = await fetch(CONFIG.formEndpoint, {
            method: "POST",
            headers: { "Accept": "application/json", "Content-Type": "application/json" },
            body: JSON.stringify({ email: value })
          });
          if (!res.ok) throw new Error("Request failed");
        } catch (err) {
          form.removeAttribute("aria-busy");
          say("Something went wrong — try again", true);
          return;
        }
      }

      form.removeAttribute("aria-busy");
      input.value = "";
      input.disabled = true;
      say("You are on the list. We will be in touch.");
    });

    input.addEventListener("input", () => {
      msg.classList.remove("is-on", "is-err");
    });
  })();

})();
