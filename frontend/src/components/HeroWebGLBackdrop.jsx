import { useEffect, useRef } from 'react';

/**
 * Interactive 3D WebGL Hero Backdrop:
 * Renders an architectural 3D wireframe polyhedron lattice + ambient emerald depth veil + glowing motes.
 * Uses pure compositor-friendly GPU transforms with full pause & WebGL context-loss handling.
 */
export default function HeroWebGLBackdrop({ paused = false }) {
  const canvasRef = useRef(null);
  const pausedRef = useRef(paused);

  useEffect(() => {
    pausedRef.current = paused;
  }, [paused]);

  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) return undefined;

    const gl = canvas.getContext('webgl', {
      alpha: true,
      antialias: true,
      powerPreference: 'low-power',
    });
    if (!gl) return undefined;

    const veilVertSrc = `
      attribute vec2 aPos;
      varying vec2 vUv;
      void main() {
        vUv = aPos * 0.5 + 0.5;
        gl_Position = vec4(aPos, 0.0, 1.0);
      }
    `;

    const veilFragSrc = `
      precision mediump float;
      varying vec2 vUv;
      uniform float uTime;
      uniform vec2 uMouse;
      uniform vec2 uRes;

      void main() {
        vec2 uv = (vUv - 0.5) * vec2(uRes.x / max(uRes.y, 1.0), 1.0);

        float waveA = sin(uv.x * 1.45 + uTime * 0.22 + cos(uv.y * 1.8 - uTime * 0.16));
        float waveB = cos(uv.x * 1.15 - uTime * 0.18 + sin(uv.y * 1.35 + uTime * 0.14));
        float aurora = smoothstep(-0.25, 1.15, waveA * 0.55 + waveB * 0.45)
                     * smoothstep(-0.6, 0.7, uv.y);

        vec2 pointerPos = vec2((uMouse.x - 0.5) * 0.55, (0.5 - uMouse.y) * 0.35);
        float pointerGlow = exp(-length(uv - pointerPos) * 2.0);

        vec3 emeraldCol = vec3(0.24, 0.74, 0.54);
        vec3 deepShade  = vec3(0.05, 0.24, 0.18);

        vec3 color = mix(deepShade, emeraldCol, clamp(aurora * 0.65 + pointerGlow * 0.42, 0.0, 1.0));
        float alpha = clamp(aurora * 0.13 + pointerGlow * 0.11, 0.0, 0.26);
        gl_FragColor = vec4(color, alpha);
      }
    `;

    // 3D Projected Wireframe Geodesic Polyhedron + Orbit Ring
    const meshVertSrc = `
      attribute vec3 aVert;
      uniform float uTime;
      uniform vec2 uMouse;
      uniform float uAspect;
      varying float vDepth;

      void main() {
        float ax = uTime * 0.18 + (uMouse.y - 0.5) * 0.55;
        float ay = uTime * 0.26 + (uMouse.x - 0.5) * 0.75;
        float az = uTime * 0.08;

        // Rotate Y
        float cy = cos(ay), sy = sin(ay);
        vec3 p = vec3(aVert.x * cy + aVert.z * sy, aVert.y, -aVert.x * sy + aVert.z * cy);

        // Rotate X
        float cx = cos(ax), sx = sin(ax);
        p = vec3(p.x, p.y * cx - p.z * sx, p.y * sx + p.z * cx);

        // Subtle Rotate Z
        float cz = cos(az), sz = sin(az);
        p = vec3(p.x * cz - p.y * sz, p.x * sz + p.y * cz, p.z);

        // Position centered behind right/mid canvas in perspective space
        float dist = 3.2 - p.z;
        float scale = 1.65 / max(dist, 0.8);
        vec2 offset = vec2(uAspect > 1.15 ? 0.32 : 0.0, 0.02);
        vec2 clip = vec2(p.x * scale / max(uAspect, 0.75), p.y * scale) + offset;

        vDepth = clamp((p.z + 1.2) * 0.45, 0.12, 1.0);
        gl_Position = vec4(clip, 0.0, 1.0);
      }
    `;

    const meshFragSrc = `
      precision mediump float;
      varying float vDepth;

      void main() {
        vec3 lineCol = mix(vec3(0.42, 0.85, 0.67), vec3(0.92, 0.84, 0.58), vDepth * 0.35);
        gl_FragColor = vec4(lineCol, vDepth * 0.24);
      }
    `;

    const ptVertSrc = `
      attribute vec3 aSeed;
      uniform float uTime;
      uniform vec2 uMouse;
      uniform float uDpr;
      varying float vAlpha;

      void main() {
        float phase = aSeed.z * 6.28318;
        float x = aSeed.x + sin(uTime * (0.12 + aSeed.z * 0.09) + phase) * 0.08;
        float y = aSeed.y + cos(uTime * (0.10 + aSeed.z * 0.08) + phase * 1.2) * 0.07;

        vec2 mOffset = (uMouse - 0.5) * (0.04 + aSeed.z * 0.06);
        vec2 pos = vec2(x, y) - mOffset;

        gl_Position = vec4(pos, 0.0, 1.0);
        gl_PointSize = (2.0 + aSeed.z * 2.8) * uDpr;
        vAlpha = 0.14 + 0.22 * (0.5 + 0.5 * sin(uTime * 0.6 + phase));
      }
    `;

    const ptFragSrc = `
      precision mediump float;
      varying float vAlpha;

      void main() {
        float d = length(gl_PointCoord - vec2(0.5));
        if (d > 0.5) discard;
        float radial = pow(1.0 - d * 2.0, 2.0);
        vec3 col = vec3(0.74, 0.94, 0.84);
        gl_FragColor = vec4(col, radial * vAlpha);
      }
    `;

    function compile(type, src) {
      const sh = gl.createShader(type);
      if (!sh) return null;
      gl.shaderSource(sh, src);
      gl.compileShader(sh);
      if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) {
        gl.deleteShader(sh);
        return null;
      }
      return sh;
    }

    function createProgram(vSrc, fSrc) {
      const vs = compile(gl.VERTEX_SHADER, vSrc);
      const fs = compile(gl.FRAGMENT_SHADER, fSrc);
      if (!vs || !fs) return null;
      const p = gl.createProgram();
      gl.attachShader(p, vs);
      gl.attachShader(p, fs);
      gl.linkProgram(p);
      gl.deleteShader(vs);
      gl.deleteShader(fs);
      if (!gl.getProgramParameter(p, gl.LINK_STATUS)) {
        gl.deleteProgram(p);
        return null;
      }
      return p;
    }

    const veilProg = createProgram(veilVertSrc, veilFragSrc);
    const meshProg = createProgram(meshVertSrc, meshFragSrc);
    const ptProg = createProgram(ptVertSrc, ptFragSrc);
    if (!veilProg || !meshProg || !ptProg) return undefined;

    // Build icosahedron wireframe edges + outer orbital ring
    const t = (1 + Math.sqrt(5)) / 2;
    const rawVerts = [
      [-1, t, 0], [1, t, 0], [-1, -t, 0], [1, -t, 0],
      [0, -1, t], [0, 1, t], [0, -1, -t], [0, 1, -t],
      [t, 0, -1], [t, 0, 1], [-t, 0, -1], [-t, 0, 1],
    ].map(([x, y, z]) => {
      const len = Math.hypot(x, y, z);
      return [x / len, y / len, z / len];
    });
    const faces = [
      [0,11,5],[0,5,1],[0,1,7],[0,7,10],[0,10,11],
      [1,5,9],[5,11,4],[11,10,2],[10,7,6],[7,1,8],
      [3,9,4],[3,4,2],[3,2,6],[3,6,8],[3,8,9],
      [4,9,5],[2,4,11],[6,2,10],[8,6,7],[9,8,1],
    ];
    const edgeSet = new Set();
    const edgeVerts = [];
    faces.forEach(([a, b, c]) => {
      [[a, b], [b, c], [c, a]].forEach(([u, v]) => {
        const key = u < v ? `${u}-${v}` : `${v}-${u}`;
        if (!edgeSet.has(key)) {
          edgeSet.add(key);
          edgeVerts.push(...rawVerts[u], ...rawVerts[v]);
        }
      });
    });
    // Add subtle outer orbital ring segments
    const ringSegs = 36;
    const ringRadius = 1.38;
    for (let i = 0; i < ringSegs; i += 1) {
      const a1 = (i / ringSegs) * Math.PI * 2;
      const a2 = ((i + 1) / ringSegs) * Math.PI * 2;
      edgeVerts.push(
        Math.cos(a1) * ringRadius, Math.sin(a1) * ringRadius * 0.42, Math.sin(a1) * ringRadius,
        Math.cos(a2) * ringRadius, Math.sin(a2) * ringRadius * 0.42, Math.sin(a2) * ringRadius
      );
    }

    const quadBuf = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, quadBuf);
    gl.bufferData(
      gl.ARRAY_BUFFER,
      new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]),
      gl.STATIC_DRAW
    );

    const meshBuf = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, meshBuf);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(edgeVerts), gl.STATIC_DRAW);
    const meshVertCount = edgeVerts.length / 3;

    const PARTICLE_COUNT = 34;
    const ptData = new Float32Array(PARTICLE_COUNT * 3);
    for (let i = 0; i < PARTICLE_COUNT; i += 1) {
      const s1 = Math.sin((i + 1) * 12.9898) * 43758.5453;
      const s2 = Math.sin((i + 1) * 78.233) * 24634.6345;
      const s3 = Math.sin((i + 1) * 39.425) * 19283.1729;
      ptData[i * 3] = ((s1 - Math.floor(s1)) * 2 - 1) * 0.94;
      ptData[i * 3 + 1] = ((s2 - Math.floor(s2)) * 2 - 1) * 0.88;
      ptData[i * 3 + 2] = s3 - Math.floor(s3);
    }

    const ptBuf = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, ptBuf);
    gl.bufferData(gl.ARRAY_BUFFER, ptData, gl.STATIC_DRAW);

    const gPos = gl.getAttribLocation(veilProg, 'aPos');
    const gTime = gl.getUniformLocation(veilProg, 'uTime');
    const gMouse = gl.getUniformLocation(veilProg, 'uMouse');
    const gRes = gl.getUniformLocation(veilProg, 'uRes');

    const mVert = gl.getAttribLocation(meshProg, 'aVert');
    const mTime = gl.getUniformLocation(meshProg, 'uTime');
    const mMouse = gl.getUniformLocation(meshProg, 'uMouse');
    const mAspect = gl.getUniformLocation(meshProg, 'uAspect');

    const pSeed = gl.getAttribLocation(ptProg, 'aSeed');
    const pTime = gl.getUniformLocation(ptProg, 'uTime');
    const pMouse = gl.getUniformLocation(ptProg, 'uMouse');
    const pDpr = gl.getUniformLocation(ptProg, 'uDpr');

    gl.enable(gl.BLEND);
    gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);

    let targetX = 0.5;
    let targetY = 0.5;
    let curX = 0.5;
    let curY = 0.5;
    let dpr = 1;
    let rafId = 0;
    let lost = false;
    let simTime = 0;
    let lastStamp = performance.now();

    function resize() {
      dpr = Math.min(window.devicePixelRatio || 1, 1.5);
      const w = Math.max(1, Math.floor(canvas.clientWidth * dpr));
      const h = Math.max(1, Math.floor(canvas.clientHeight * dpr));
      if (canvas.width !== w || canvas.height !== h) {
        canvas.width = w;
        canvas.height = h;
        gl.viewport(0, 0, w, h);
      }
    }

    function onPointerMove(e) {
      const r = canvas.getBoundingClientRect();
      if (!r.width || !r.height) return;
      targetX = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width));
      targetY = Math.min(1, Math.max(0, (e.clientY - r.top) / r.height));
    }

    function onContextLost(e) {
      e.preventDefault();
      lost = true;
      window.cancelAnimationFrame(rafId);
    }

    const heroParent = canvas.parentElement;
    heroParent?.addEventListener('pointermove', onPointerMove, { passive: true });
    canvas.addEventListener('webglcontextlost', onContextLost);
    window.addEventListener('resize', resize, { passive: true });
    resize();

    function render(now) {
      if (lost) return;
      const dt = Math.min(0.05, Math.max(0, (now - lastStamp) * 0.001));
      lastStamp = now;
      if (!pausedRef.current) {
        simTime += dt;
      }

      resize();
      curX += (targetX - curX) * 0.055;
      curY += (targetY - curY) * 0.055;

      gl.clearColor(0, 0, 0, 0);
      gl.clear(gl.COLOR_BUFFER_BIT);

      gl.useProgram(veilProg);
      gl.bindBuffer(gl.ARRAY_BUFFER, quadBuf);
      gl.enableVertexAttribArray(gPos);
      gl.vertexAttribPointer(gPos, 2, gl.FLOAT, false, 0, 0);
      gl.uniform1f(gTime, simTime);
      gl.uniform2f(gMouse, curX, curY);
      gl.uniform2f(gRes, canvas.width, canvas.height);
      gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);

      gl.useProgram(meshProg);
      gl.bindBuffer(gl.ARRAY_BUFFER, meshBuf);
      gl.enableVertexAttribArray(mVert);
      gl.vertexAttribPointer(mVert, 3, gl.FLOAT, false, 0, 0);
      gl.uniform1f(mTime, simTime);
      gl.uniform2f(mMouse, curX, curY);
      gl.uniform1f(mAspect, canvas.width / Math.max(canvas.height, 1));
      gl.drawArrays(gl.LINES, 0, meshVertCount);

      gl.useProgram(ptProg);
      gl.bindBuffer(gl.ARRAY_BUFFER, ptBuf);
      gl.enableVertexAttribArray(pSeed);
      gl.vertexAttribPointer(pSeed, 3, gl.FLOAT, false, 0, 0);
      gl.uniform1f(pTime, simTime);
      gl.uniform2f(pMouse, curX, curY);
      gl.uniform1f(pDpr, dpr);
      gl.drawArrays(gl.POINTS, 0, PARTICLE_COUNT);

      rafId = window.requestAnimationFrame(render);
    }
    rafId = window.requestAnimationFrame(render);

    return () => {
      window.cancelAnimationFrame(rafId);
      window.removeEventListener('resize', resize);
      heroParent?.removeEventListener('pointermove', onPointerMove);
      canvas.removeEventListener('webglcontextlost', onContextLost);
      gl.deleteBuffer(quadBuf);
      gl.deleteBuffer(meshBuf);
      gl.deleteBuffer(ptBuf);
      gl.deleteProgram(veilProg);
      gl.deleteProgram(meshProg);
      gl.deleteProgram(ptProg);
    };
  }, []);

  return (
    <canvas
      ref={canvasRef}
      aria-hidden="true"
      className="pointer-events-none absolute inset-0 -z-10 h-full w-full opacity-90"
    />
  );
}
