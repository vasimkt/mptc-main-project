import{j as X}from"./motion-B2A1DrRH.js";import{r as h}from"./react-DaDhnUXB.js";function k({paused:g=!1}){const P=h.useRef(null),T=h.useRef(g);return h.useEffect(()=>{T.current=g},[g]),h.useEffect(()=>{const r=P.current;if(!r)return;const e=r.getContext("webgl",{alpha:!0,antialias:!0,powerPreference:"low-power"});if(!e)return;const D=`
      attribute vec2 aPos;
      varying vec2 vUv;
      void main() {
        vUv = aPos * 0.5 + 0.5;
        gl_Position = vec4(aPos, 0.0, 1.0);
      }
    `,I=`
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
    `,z=`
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
    `,O=`
      precision mediump float;
      varying float vAlpha;

      void main() {
        float d = length(gl_PointCoord - vec2(0.5));
        if (d > 0.5) discard;
        float radial = pow(1.0 - d * 2.0, 2.2);
        vec3 col = vec3(0.70, 0.92, 0.82);
        gl_FragColor = vec4(col, radial * vAlpha);
      }
    `;function M(t,o){const a=e.createShader(t);return a?(e.shaderSource(a,o),e.compileShader(a),e.getShaderParameter(a,e.COMPILE_STATUS)?a:(e.deleteShader(a),null)):null}function x(t,o){const a=M(e.VERTEX_SHADER,t),c=M(e.FRAGMENT_SHADER,o);if(!a||!c)return null;const l=e.createProgram();return e.attachShader(l,a),e.attachShader(l,c),e.linkProgram(l),e.deleteShader(a),e.deleteShader(c),e.getProgramParameter(l,e.LINK_STATUS)?l:(e.deleteProgram(l),null)}const n=x(D,I),i=x(z,O);if(!n||!i)return;const A=e.createBuffer();e.bindBuffer(e.ARRAY_BUFFER,A),e.bufferData(e.ARRAY_BUFFER,new Float32Array([-1,-1,1,-1,-1,1,1,1]),e.STATIC_DRAW);const R=26,u=new Float32Array(R*3);for(let t=0;t<R;t+=1){const o=Math.sin((t+1)*12.9898)*43758.5453,a=Math.sin((t+1)*78.233)*24634.6345,c=Math.sin((t+1)*39.425)*19283.1729;u[t*3]=((o-Math.floor(o))*2-1)*.92,u[t*3+1]=((a-Math.floor(a))*2-1)*.85,u[t*3+2]=c-Math.floor(c)}const w=e.createBuffer();e.bindBuffer(e.ARRAY_BUFFER,w),e.bufferData(e.ARRAY_BUFFER,u,e.STATIC_DRAW);const E=e.getAttribLocation(n,"aPos"),N=e.getUniformLocation(n,"uTime"),Y=e.getUniformLocation(n,"uMouse"),G=e.getUniformLocation(n,"uRes"),F=e.getAttribLocation(i,"aSeed"),H=e.getUniformLocation(i,"uTime"),V=e.getUniformLocation(i,"uMouse"),W=e.getUniformLocation(i,"uDpr");e.enable(e.BLEND),e.blendFunc(e.SRC_ALPHA,e.ONE_MINUS_SRC_ALPHA);let L=.5,_=.5,f=.5,m=.5,v=1,d=0,b=!1,S=0,B=performance.now();function p(){v=Math.min(window.devicePixelRatio||1,1.5);const t=Math.max(1,Math.floor(r.clientWidth*v)),o=Math.max(1,Math.floor(r.clientHeight*v));(r.width!==t||r.height!==o)&&(r.width=t,r.height=o,e.viewport(0,0,t,o))}function U(t){const o=r.getBoundingClientRect();!o.width||!o.height||(L=Math.min(1,Math.max(0,(t.clientX-o.left)/o.width)),_=Math.min(1,Math.max(0,(t.clientY-o.top)/o.height)))}function y(t){t.preventDefault(),b=!0,window.cancelAnimationFrame(d)}const s=r.parentElement;s==null||s.addEventListener("pointermove",U,{passive:!0}),r.addEventListener("webglcontextlost",y),window.addEventListener("resize",p,{passive:!0}),p();function C(t){if(b)return;const o=Math.min(.05,Math.max(0,(t-B)*.001));B=t,T.current||(S+=o),p(),f+=(L-f)*.05,m+=(_-m)*.05,e.clearColor(0,0,0,0),e.clear(e.COLOR_BUFFER_BIT),e.useProgram(n),e.bindBuffer(e.ARRAY_BUFFER,A),e.enableVertexAttribArray(E),e.vertexAttribPointer(E,2,e.FLOAT,!1,0,0),e.uniform1f(N,S),e.uniform2f(Y,f,m),e.uniform2f(G,r.width,r.height),e.drawArrays(e.TRIANGLE_STRIP,0,4),e.useProgram(i),e.bindBuffer(e.ARRAY_BUFFER,w),e.enableVertexAttribArray(F),e.vertexAttribPointer(F,3,e.FLOAT,!1,0,0),e.uniform1f(H,S),e.uniform2f(V,f,m),e.uniform1f(W,v),e.drawArrays(e.POINTS,0,R),d=window.requestAnimationFrame(C)}return d=window.requestAnimationFrame(C),()=>{window.cancelAnimationFrame(d),window.removeEventListener("resize",p),s==null||s.removeEventListener("pointermove",U),r.removeEventListener("webglcontextlost",y),e.deleteBuffer(A),e.deleteBuffer(w),e.deleteProgram(n),e.deleteProgram(i)}},[]),X.jsx("canvas",{ref:P,"aria-hidden":"true",className:"pointer-events-none absolute inset-0 -z-10 h-full w-full opacity-75"})}export{k as default};
