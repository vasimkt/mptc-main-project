import { useEffect, useRef } from 'react';

/**
 * Restrained ambient WebGL light atmosphere for the Hero backdrop:
 * Soft drifting emerald atmospheric waves + faint calm ambient dust motes.
 * Zero harsh laser grids; compositor-lightweight with full pause & cleanup support.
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

        // Gentle atmospheric emerald light veil
        float waveA = sin(uv.x * 1.45 + uTime * 0.18 + cos(uv.y * 1.9 - uTime * 0.14));
        float waveB = cos(uv.x * 1.15 - uTime * 0.15 + sin(uv.y * 1.4 + uTime * 0.12));
        float aurora = smoothstep(-0.3, 1.2, waveA * 0.55 + waveB * 0.45)
                     * smoothstep(-0.55, 0.65, uv.y);

        vec2 pointerPos = vec2((uMouse.x - 0.5) * 0.45, (uMouse.y - 0.5) * 0.28);
        float pointerGlow = exp(-length(uv - pointerPos) * 2.1);

        vec3 emeraldCol = vec3(0.20, 0.68, 0.50);
        vec3 deepShade  = vec3(0.05, 0.24, 0.18);

        vec3 color = mix(deepShade, emeraldCol, clamp(aurora * 0.58 + pointerGlow * 0.35, 0.0, 1.0));
        float alpha = clamp(aurora * 0.10 + pointerGlow * 0.09, 0.0, 0.22);
        gl_FragColor = vec4(color, alpha);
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
        float x = aSeed.x + sin(uTime * (0.09 + aSeed.z * 0.07) + phase) * 0.07;
        float y = aSeed.y + cos(uTime * (0.08 + aSeed.z * 0.06) + phase * 1.2) * 0.06;

        vec2 mOffset = (uMouse - 0.5) * (0.03 + aSeed.z * 0.04);
        vec2 pos = vec2(x, y) - mOffset;

        gl_Position = vec4(pos, 0.0, 1.0);
        gl_PointSize = (1.8 + aSeed.z * 2.4) * uDpr;
        vAlpha = 0.10 + 0.16 * (0.5 + 0.5 * sin(uTime * 0.5 + phase));
      }
    `;

    const ptFragSrc = `
      precision mediump float;
      varying float vAlpha;

      void main() {
        float d = length(gl_PointCoord - vec2(0.5));
        if (d > 0.5) discard;
        float radial = pow(1.0 - d * 2.0, 2.2);
        vec3 col = vec3(0.70, 0.92, 0.82);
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
    const ptProg = createProgram(ptVertSrc, ptFragSrc);
    if (!veilProg || !ptProg) return undefined;

    const quadBuf = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, quadBuf);
    gl.bufferData(
      gl.ARRAY_BUFFER,
      new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]),
      gl.STATIC_DRAW
    );

    const PARTICLE_COUNT = 26;
    const ptData = new Float32Array(PARTICLE_COUNT * 3);
    for (let i = 0; i < PARTICLE_COUNT; i += 1) {
      const s1 = Math.sin((i + 1) * 12.9898) * 43758.5453;
      const s2 = Math.sin((i + 1) * 78.233) * 24634.6345;
      const s3 = Math.sin((i + 1) * 39.425) * 19283.1729;
      ptData[i * 3] = ((s1 - Math.floor(s1)) * 2 - 1) * 0.92;
      ptData[i * 3 + 1] = ((s2 - Math.floor(s2)) * 2 - 1) * 0.85;
      ptData[i * 3 + 2] = s3 - Math.floor(s3);
    }

    const ptBuf = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, ptBuf);
    gl.bufferData(gl.ARRAY_BUFFER, ptData, gl.STATIC_DRAW);

    const gPos = gl.getAttribLocation(veilProg, 'aPos');
    const gTime = gl.getUniformLocation(veilProg, 'uTime');
    const gMouse = gl.getUniformLocation(veilProg, 'uMouse');
    const gRes = gl.getUniformLocation(veilProg, 'uRes');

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
      curX += (targetX - curX) * 0.05;
      curY += (targetY - curY) * 0.05;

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
      gl.deleteBuffer(ptBuf);
      gl.deleteProgram(veilProg);
      gl.deleteProgram(ptProg);
    };
  }, []);

  return (
    <canvas
      ref={canvasRef}
      aria-hidden="true"
      className="pointer-events-none absolute inset-0 -z-10 h-full w-full opacity-75"
    />
  );
}
