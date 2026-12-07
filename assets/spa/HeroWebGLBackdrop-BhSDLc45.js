import{j as k}from"./motion-B2A1DrRH.js";import{r as h}from"./react-DaDhnUXB.js";function q({paused:g=!1}){const x=h.useRef(null),M=h.useRef(g);return h.useEffect(()=>{M.current=g},[g]),h.useEffect(()=>{const r=x.current;if(!r)return;const e=r.getContext("webgl",{alpha:!0,antialias:!0,powerPreference:"low-power"});if(!e)return;e.getExtension("OES_standard_derivatives");const z=`
      attribute vec2 aPos;
      varying vec2 vUv;
      void main() {
        vUv = aPos * 0.5 + 0.5;
        gl_Position = vec4(aPos, 0.0, 1.0);
      }
    `,D=`
      precision mediump float;
      varying vec2 vUv;
      uniform float uTime;
      uniform vec2 uMouse;
      uniform vec2 uRes;

      void main() {
        vec2 uv = (vUv - 0.5) * vec2(uRes.x / max(uRes.y, 1.0), 1.0);
        float horizon = 0.14 + (uMouse.y - 0.5) * 0.05;
        float depth = max(0.06, horizon - uv.y);
        float perspectiveX = (uv.x + (uMouse.x - 0.5) * 0.22) / depth;
        float perspectiveZ = (0.38 / depth) + uTime * 0.15;

        vec2 grid = abs(fract(vec2(perspectiveX * 0.85, perspectiveZ) - 0.5) - 0.5)
                  / max(vec2(0.001), fwidth(vec2(perspectiveX * 0.85, perspectiveZ)));
        float line = 1.0 - min(min(grid.x, grid.y), 1.0);
        float planeMask = smoothstep(horizon, horizon - 0.36, uv.y) * smoothstep(-0.78, -0.04, uv.y);

        // Organic aurora ribbons drifting across the upper canopy
        float waveA = sin(uv.x * 2.4 + uTime * 0.35 + cos(uv.y * 3.1 - uTime * 0.22));
        float waveB = cos(uv.x * 1.7 - uTime * 0.28 + sin(uv.y * 2.2 + uTime * 0.19));
        float aurora = smoothstep(-0.2, 1.15, waveA * 0.55 + waveB * 0.45)
                     * smoothstep(-0.25, 0.55, uv.y);

        vec2 pointerPos = vec2((uMouse.x - 0.5) * 0.55, (uMouse.y - 0.5) * 0.35);
        float pointerGlow = exp(-length(uv - pointerPos) * 2.6);

        vec3 emeraldCol = vec3(0.22, 0.85, 0.62);
        vec3 goldTint   = vec3(0.90, 0.72, 0.32);
        vec3 deepShade  = vec3(0.06, 0.32, 0.24);

        vec3 color = mix(deepShade, emeraldCol, clamp(line * planeMask + aurora * 0.62, 0.0, 1.0));
        color = mix(color, goldTint, pointerGlow * 0.28 + aurora * 0.14);

        float alpha = clamp(line * planeMask * 0.20 + aurora * 0.14 + pointerGlow * 0.18, 0.0, 0.44);
        gl_FragColor = vec4(color, alpha);
      }
    `,O=`
      attribute vec3 aSeed;
      uniform float uTime;
      uniform vec2 uMouse;
      uniform float uDpr;
      varying float vAlpha;
      varying float vWarm;

      void main() {
        float phase = aSeed.z * 6.28318;
        float x = aSeed.x + sin(uTime * (0.16 + aSeed.z * 0.14) + phase) * 0.11;
        float y = aSeed.y + cos(uTime * (0.13 + aSeed.z * 0.11) + phase * 1.3) * 0.09;

        vec2 mOffset = (uMouse - 0.5) * (0.06 + aSeed.z * 0.10);
        vec2 pos = vec2(x, y) - mOffset;

        gl_Position = vec4(pos, 0.0, 1.0);
        gl_PointSize = (2.6 + aSeed.z * 4.4) * uDpr;
        vAlpha = 0.26 + 0.42 * (0.5 + 0.5 * sin(uTime * 0.85 + phase));
        vWarm = step(0.76, aSeed.z);
      }
    `,I=`
      precision mediump float;
      varying float vAlpha;
      varying float vWarm;

      void main() {
        float d = length(gl_PointCoord - vec2(0.5));
        if (d > 0.5) discard;
        float radial = pow(1.0 - d * 2.0, 2.0);
        vec3 col = mix(vec3(0.45, 0.94, 0.74), vec3(0.98, 0.82, 0.45), vWarm);
        gl_FragColor = vec4(col, radial * vAlpha);
      }
    `;function T(t,o){const a=e.createShader(t);return a?(e.shaderSource(a,o),e.compileShader(a),e.getShaderParameter(a,e.COMPILE_STATUS)?a:(e.deleteShader(a),null)):null}function P(t,o){const a=T(e.VERTEX_SHADER,t),c=T(e.FRAGMENT_SHADER,o);if(!a||!c)return null;const l=e.createProgram();return e.attachShader(l,a),e.attachShader(l,c),e.linkProgram(l),e.deleteShader(a),e.deleteShader(c),e.getProgramParameter(l,e.LINK_STATUS)?l:(e.deleteProgram(l),null)}const i=P(z,D),n=P(O,I);if(!i||!n)return;const A=e.createBuffer();e.bindBuffer(e.ARRAY_BUFFER,A),e.bufferData(e.ARRAY_BUFFER,new Float32Array([-1,-1,1,-1,-1,1,1,1]),e.STATIC_DRAW);const R=54,u=new Float32Array(R*3);for(let t=0;t<R;t+=1){const o=Math.sin((t+1)*12.9898)*43758.5453,a=Math.sin((t+1)*78.233)*24634.6345,c=Math.sin((t+1)*39.425)*19283.1729;u[t*3]=((o-Math.floor(o))*2-1)*.92,u[t*3+1]=((a-Math.floor(a))*2-1)*.85,u[t*3+2]=c-Math.floor(c)}const S=e.createBuffer();e.bindBuffer(e.ARRAY_BUFFER,S),e.bufferData(e.ARRAY_BUFFER,u,e.STATIC_DRAW);const E=e.getAttribLocation(i,"aPos"),N=e.getUniformLocation(i,"uTime"),Y=e.getUniformLocation(i,"uMouse"),W=e.getUniformLocation(i,"uRes"),F=e.getAttribLocation(n,"aSeed"),X=e.getUniformLocation(n,"uTime"),G=e.getUniformLocation(n,"uMouse"),H=e.getUniformLocation(n,"uDpr");e.enable(e.BLEND),e.blendFunc(e.SRC_ALPHA,e.ONE_MINUS_SRC_ALPHA);let _=.5,y=.5,f=.5,v=.5,m=1,d=0,b=!1,w=0,L=performance.now();function p(){m=Math.min(window.devicePixelRatio||1,1.5);const t=Math.max(1,Math.floor(r.clientWidth*m)),o=Math.max(1,Math.floor(r.clientHeight*m));(r.width!==t||r.height!==o)&&(r.width=t,r.height=o,e.viewport(0,0,t,o))}function B(t){const o=r.getBoundingClientRect();!o.width||!o.height||(_=Math.min(1,Math.max(0,(t.clientX-o.left)/o.width)),y=Math.min(1,Math.max(0,(t.clientY-o.top)/o.height)))}function U(t){t.preventDefault(),b=!0,window.cancelAnimationFrame(d)}const s=r.parentElement;s==null||s.addEventListener("pointermove",B,{passive:!0}),r.addEventListener("webglcontextlost",U),window.addEventListener("resize",p,{passive:!0}),p();function C(t){if(b)return;const o=Math.min(.05,Math.max(0,(t-L)*.001));L=t,M.current||(w+=o),p(),f+=(_-f)*.06,v+=(y-v)*.06,e.clearColor(0,0,0,0),e.clear(e.COLOR_BUFFER_BIT),e.useProgram(i),e.bindBuffer(e.ARRAY_BUFFER,A),e.enableVertexAttribArray(E),e.vertexAttribPointer(E,2,e.FLOAT,!1,0,0),e.uniform1f(N,w),e.uniform2f(Y,f,v),e.uniform2f(W,r.width,r.height),e.drawArrays(e.TRIANGLE_STRIP,0,4),e.useProgram(n),e.bindBuffer(e.ARRAY_BUFFER,S),e.enableVertexAttribArray(F),e.vertexAttribPointer(F,3,e.FLOAT,!1,0,0),e.uniform1f(X,w),e.uniform2f(G,f,v),e.uniform1f(H,m),e.drawArrays(e.POINTS,0,R),d=window.requestAnimationFrame(C)}return d=window.requestAnimationFrame(C),()=>{window.cancelAnimationFrame(d),window.removeEventListener("resize",p),s==null||s.removeEventListener("pointermove",B),r.removeEventListener("webglcontextlost",U),e.deleteBuffer(A),e.deleteBuffer(S),e.deleteProgram(i),e.deleteProgram(n)}},[]),k.jsx("canvas",{ref:x,"aria-hidden":"true",className:"pointer-events-none absolute inset-0 -z-10 h-full w-full opacity-90"})}export{q as default};
