import{j as ce}from"./motion-B2A1DrRH.js";import{r as S}from"./react-DaDhnUXB.js";function ue({paused:M=!1}){const b=S.useRef(null),L=S.useRef(M);return S.useEffect(()=>{L.current=M},[M]),S.useEffect(()=>{const a=b.current;if(!a)return;const e=a.getContext("webgl",{alpha:!0,antialias:!0,powerPreference:"low-power"});if(!e)return;const X=`
      attribute vec2 aPos;
      varying vec2 vUv;
      void main() {
        vUv = aPos * 0.5 + 0.5;
        gl_Position = vec4(aPos, 0.0, 1.0);
      }
    `,q=`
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
    `,$=`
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
    `,j=`
      precision mediump float;
      varying float vDepth;

      void main() {
        vec3 lineCol = mix(vec3(0.42, 0.85, 0.67), vec3(0.92, 0.84, 0.58), vDepth * 0.35);
        gl_FragColor = vec4(lineCol, vDepth * 0.24);
      }
    `,k=`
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
    `,K=`
      precision mediump float;
      varying float vAlpha;

      void main() {
        float d = length(gl_PointCoord - vec2(0.5));
        if (d > 0.5) discard;
        float radial = pow(1.0 - d * 2.0, 2.0);
        vec3 col = vec3(0.74, 0.94, 0.84);
        gl_FragColor = vec4(col, radial * vAlpha);
      }
    `;function _(t,o){const r=e.createShader(t);return r?(e.shaderSource(r,o),e.compileShader(r),e.getShaderParameter(r,e.COMPILE_STATUS)?r:(e.deleteShader(r),null)):null}function w(t,o){const r=_(e.VERTEX_SHADER,t),n=_(e.FRAGMENT_SHADER,o);if(!r||!n)return null;const s=e.createProgram();return e.attachShader(s,r),e.attachShader(s,n),e.linkProgram(s),e.deleteShader(r),e.deleteShader(n),e.getProgramParameter(s,e.LINK_STATUS)?s:(e.deleteProgram(s),null)}const c=w(X,q),l=w($,j),f=w(k,K);if(!c||!l||!f)return;const i=(1+Math.sqrt(5))/2,B=[[-1,i,0],[1,i,0],[-1,-i,0],[1,-i,0],[0,-1,i],[0,1,i],[0,-1,-i],[0,1,-i],[i,0,-1],[i,0,1],[-i,0,-1],[-i,0,1]].map(([t,o,r])=>{const n=Math.hypot(t,o,r);return[t/n,o/n,r/n]}),Z=[[0,11,5],[0,5,1],[0,1,7],[0,7,10],[0,10,11],[1,5,9],[5,11,4],[11,10,2],[10,7,6],[7,1,8],[3,9,4],[3,4,2],[3,2,6],[3,6,8],[3,8,9],[4,9,5],[2,4,11],[6,2,10],[8,6,7],[9,8,1]],U=new Set,p=[];Z.forEach(([t,o,r])=>{[[t,o],[o,r],[r,t]].forEach(([n,s])=>{const W=n<s?`${n}-${s}`:`${s}-${n}`;U.has(W)||(U.add(W),p.push(...B[n],...B[s]))})});const y=36,u=1.38;for(let t=0;t<y;t+=1){const o=t/y*Math.PI*2,r=(t+1)/y*Math.PI*2;p.push(Math.cos(o)*u,Math.sin(o)*u*.42,Math.sin(o)*u,Math.cos(r)*u,Math.sin(r)*u*.42,Math.sin(r)*u)}const T=e.createBuffer();e.bindBuffer(e.ARRAY_BUFFER,T),e.bufferData(e.ARRAY_BUFFER,new Float32Array([-1,-1,1,-1,-1,1,1,1]),e.STATIC_DRAW);const P=e.createBuffer();e.bindBuffer(e.ARRAY_BUFFER,P),e.bufferData(e.ARRAY_BUFFER,new Float32Array(p),e.STATIC_DRAW);const J=p.length/3,F=34,h=new Float32Array(F*3);for(let t=0;t<F;t+=1){const o=Math.sin((t+1)*12.9898)*43758.5453,r=Math.sin((t+1)*78.233)*24634.6345,n=Math.sin((t+1)*39.425)*19283.1729;h[t*3]=((o-Math.floor(o))*2-1)*.94,h[t*3+1]=((r-Math.floor(r))*2-1)*.88,h[t*3+2]=n-Math.floor(n)}const E=e.createBuffer();e.bindBuffer(e.ARRAY_BUFFER,E),e.bufferData(e.ARRAY_BUFFER,h,e.STATIC_DRAW);const z=e.getAttribLocation(c,"aPos"),Q=e.getUniformLocation(c,"uTime"),ee=e.getUniformLocation(c,"uMouse"),te=e.getUniformLocation(c,"uRes"),C=e.getAttribLocation(l,"aVert"),oe=e.getUniformLocation(l,"uTime"),re=e.getUniformLocation(l,"uMouse"),ae=e.getUniformLocation(l,"uAspect"),D=e.getAttribLocation(f,"aSeed"),ne=e.getUniformLocation(f,"uTime"),ie=e.getUniformLocation(f,"uMouse"),se=e.getUniformLocation(f,"uDpr");e.enable(e.BLEND),e.blendFunc(e.SRC_ALPHA,e.ONE_MINUS_SRC_ALPHA);let V=.5,I=.5,v=.5,d=.5,g=1,A=0,Y=!1,R=0,O=performance.now();function x(){g=Math.min(window.devicePixelRatio||1,1.5);const t=Math.max(1,Math.floor(a.clientWidth*g)),o=Math.max(1,Math.floor(a.clientHeight*g));(a.width!==t||a.height!==o)&&(a.width=t,a.height=o,e.viewport(0,0,t,o))}function N(t){const o=a.getBoundingClientRect();!o.width||!o.height||(V=Math.min(1,Math.max(0,(t.clientX-o.left)/o.width)),I=Math.min(1,Math.max(0,(t.clientY-o.top)/o.height)))}function G(t){t.preventDefault(),Y=!0,window.cancelAnimationFrame(A)}const m=a.parentElement;m==null||m.addEventListener("pointermove",N,{passive:!0}),a.addEventListener("webglcontextlost",G),window.addEventListener("resize",x,{passive:!0}),x();function H(t){if(Y)return;const o=Math.min(.05,Math.max(0,(t-O)*.001));O=t,L.current||(R+=o),x(),v+=(V-v)*.055,d+=(I-d)*.055,e.clearColor(0,0,0,0),e.clear(e.COLOR_BUFFER_BIT),e.useProgram(c),e.bindBuffer(e.ARRAY_BUFFER,T),e.enableVertexAttribArray(z),e.vertexAttribPointer(z,2,e.FLOAT,!1,0,0),e.uniform1f(Q,R),e.uniform2f(ee,v,d),e.uniform2f(te,a.width,a.height),e.drawArrays(e.TRIANGLE_STRIP,0,4),e.useProgram(l),e.bindBuffer(e.ARRAY_BUFFER,P),e.enableVertexAttribArray(C),e.vertexAttribPointer(C,3,e.FLOAT,!1,0,0),e.uniform1f(oe,R),e.uniform2f(re,v,d),e.uniform1f(ae,a.width/Math.max(a.height,1)),e.drawArrays(e.LINES,0,J),e.useProgram(f),e.bindBuffer(e.ARRAY_BUFFER,E),e.enableVertexAttribArray(D),e.vertexAttribPointer(D,3,e.FLOAT,!1,0,0),e.uniform1f(ne,R),e.uniform2f(ie,v,d),e.uniform1f(se,g),e.drawArrays(e.POINTS,0,F),A=window.requestAnimationFrame(H)}return A=window.requestAnimationFrame(H),()=>{window.cancelAnimationFrame(A),window.removeEventListener("resize",x),m==null||m.removeEventListener("pointermove",N),a.removeEventListener("webglcontextlost",G),e.deleteBuffer(T),e.deleteBuffer(P),e.deleteBuffer(E),e.deleteProgram(c),e.deleteProgram(l),e.deleteProgram(f)}},[]),ce.jsx("canvas",{ref:b,"aria-hidden":"true",className:"pointer-events-none absolute inset-0 -z-10 h-full w-full opacity-90"})}export{ue as default};
