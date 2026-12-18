"use strict";(()=>{var G=`/* anchored to what the visitor sees: --silc-vv-* are the visual viewport's offsets inside the layout viewport, set by
   the loader (a page wider than a phone widens the layout viewport fixed elements use; go-live 2026-10-12) */
:host {
  all: initial;
  position: fixed;
  right: calc(20px + var(--silc-vv-right, 0px));
  bottom: calc(20px + var(--silc-vv-bottom, 0px));
  z-index: 2147483000;
  font-family: inherit;
}
:host([data-position='left']) {
  right: auto;
  left: calc(20px + var(--silc-vv-left, 0px));
}
/* the layout viewport's bottom-right corner, measured by the loader */
.vp {
  position: fixed;
  right: 0;
  bottom: 0;
  width: 0;
  height: 0;
  visibility: hidden;
  pointer-events: none;
}
.launcher {
  position: relative;
  width: 60px;
  height: 60px;
  border-radius: 50%;
  border: 0;
  cursor: pointer;
  color: #fff;
  background: var(--silc-accent, #f85112);
  box-shadow: 0 8px 20px rgba(16, 36, 61, 0.28);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 0;
}
.launcher:focus-visible {
  outline: 2px solid var(--silc-head, #10243d);
  outline-offset: 3px;
}
.launcher .i-close {
  display: none;
}
:host(.is-open) .launcher .i-chat {
  display: none;
}
:host(.is-open) .launcher .i-close {
  display: block;
}
:host(.is-loading) .launcher {
  opacity: 0.85;
  cursor: progress;
}
.badge {
  position: absolute;
  top: -4px;
  right: -4px;
  min-width: 22px;
  height: 22px;
  padding: 0 6px;
  box-sizing: border-box;
  border-radius: 11px;
  border: 2px solid #fff;
  background: var(--silc-head, #10243d);
  color: #fff;
  font: 700 11px/18px system-ui, -apple-system, 'Segoe UI', sans-serif;
  text-align: center;
}
.badge[hidden] {
  display: none;
}
:host(.is-open) .badge {
  display: none;
}
@media (max-width: 480px) {
  :host(.is-open) .launcher {
    display: none;
  }
}
@media (prefers-reduced-motion: no-preference) {
  .launcher {
    transition: transform 0.15s;
  }
  .launcher:hover {
    transform: scale(1.05);
  }
}

/* "Chat with us" next to the round button */
.launcher.has-label {
  width: auto;
  min-width: 60px;
  padding: 0 20px 0 16px;
  border-radius: 30px;
  gap: 8px;
  font: 600 15px/1 system-ui, -apple-system, 'Segoe UI', sans-serif;
}
:host(.is-open) .launcher.has-label {
  width: 60px;
  padding: 0;
  border-radius: 50%;
}
:host(.is-open) .l-text {
  display: none;
}
`;var de="AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE IS LI NO GB CH".split(" "),ue="silc_terms";function H(e){let t=/^(chat|agreed|withdrawn)\.(\d{1,12})$/.exec(e.cookie(ue)||"");return t?{state:t[1],at:Number(t[2])*1e3}:null}function K(e){return e.cookie((e.wpPrefix||"wp_consent")+"_statistics")}function _(e,t){let n=t.cookie("si_consent");return(e==="auto"||e==="si_consent")&&n==="denied"?!0:(e==="wp_consent_api"||e==="auto"&&n!=="granted")&&K(t)==="deny"}function Q(e,t){return e!=="wp_consent_api"&&t.cookie("si_consent")==="granted"||e!=="si_consent"&&K(t)==="allow"}function X(e,t){if(e==="never"||_(e,t))return!1;if(e==="wp_consent_api"||e==="auto"&&t.cookie("si_consent")!=="granted"&&t.wpHas!==null)return t.wpHas===null?null:t.wpHas&&(!t.gpc||Q(e,t));if(Q(e,t))return!0;if(t.gpc)return!1;if(e==="si_consent"){let n=t.geo;return!n||!/^[A-Z]{2}$/.test(n)||n==="XX"||n==="T1"?null:de.indexOf(n)<0}return!0}function Z(e,t){let n=H(t);return n!==null&&(n.state==="agreed"||n.state==="chat"&&!_(e,t))}function J(){let e=window,t=null;try{t=window.sessionStorage.getItem("si_geo")||window.sessionStorage.getItem("si_consent_geo")}catch{t=null}return{cookie(n){let i="";try{i=document.cookie}catch{i=""}let a=i.match(new RegExp("(?:^|; )"+n+"=([^;]*)"));return a?decodeURIComponent(a[1]):null},gpc:navigator.globalPrivacyControl===!0,geo:t,wpHas:typeof e.wp_has_consent=="function"?!!e.wp_has_consent("statistics"):null,wpPrefix:e.consent_api&&e.consent_api.cookie_prefix||"wp_consent"}}function V(){let e={};return{on(t,n){(e[t]=e[t]||[]).push(n)},run(t,...n){(e[t]||[]).forEach(i=>i(...n))},filter(t,n,...i){return(e[t]||[]).reduce((a,s)=>s(a,...i),n)}}}function pe(e,t){let[n,i]=t.replace(/^\//,"").split("?");return e+n+(i?(e.indexOf("?")>=0?"&":"?")+i:"")}function Y(e){return{headers:t=>Object.assign({"X-SILC":"1"},t),credentials:()=>"same-origin",send:(t,n)=>fetch(pe(e,t),n),received:()=>{},around:(t,n)=>n({}),ready:()=>Promise.resolve()}}function ee(e,t){let n=t>=3e5?3:t>=12e4?2:1;return Math.max(e,Math.min(e*n,3e4))}var W=globalThis;function N(){return W.silcI18n||(W.silcI18n={words:{},plurals:""}),W.silcI18n}function te(e){let t=N();e&&e.words&&Object.assign(t.words,e.words),e&&e.plurals&&(t.plurals=e.plurals)}function ne(e){let t=N().words;return Object.prototype.hasOwnProperty.call(t,e)?t[e]:void 0}function he(e,t,n,i){let a=ne(e),s=N().plurals;if(Array.isArray(a)&&s){let r=Number(s.charAt(i<200?i:100+i%100))||0;return a[r]!==void 0?a[r]:a[a.length-1]}return i===1?t:n}function T(e,t){let n=ne(e);return typeof n=="string"?n:e}function re(e,t,n,i){return he(e,e,t,n)}function ie(e,...t){let n=0;return e.replace(/%(?:(\d+)\$)?([sdf%])/g,(i,a,s)=>{if(s==="%")return"%";let r=t[a?Number(a)-1:n++];return s==="d"?String(Math.trunc(Number(r))||0):r==null?"":String(r)})}var w=window.silcWidget,p=V(),v=Y(w?w.restUrl:""),ae="silc_watch",U="silc_unread",F=!1;function C(){return window.silcChat&&window.silcChat.mount?window.silcChat:null}var O=null,z=!1,L=null;window.silcChat=Object.assign(window.silcChat||{},{open:()=>{if(O){O();return}if(z=!0,L){let e=L;L=null,e()}}});function k(e){if(F)return null;try{return window.localStorage.getItem(e)}catch{return null}}function D(e,t){if(!F)try{window.localStorage.setItem(e,t)}catch{}}function j(){try{let e=JSON.parse(k(ae)||"[]");return Array.isArray(e)?e.filter(t=>typeof t=="string"&&/^[0-9A-Za-z]{26}$/.test(t)).slice(0,5):[]}catch{return[]}}function ge(e,t){return"events?"+["scope=visitor",...e>=0?["cursor="+e]:[],...t.map(n=>"watch[]="+n)].join("&")}function fe(e){let t=/^#?([0-9a-f]{6})$/i.exec(e.trim());if(!t)return"#d3450f";let n=[0,2,4].map(s=>parseInt(t[1].slice(s,s+2),16)),i=s=>{let r=l=>l/255<=.03928?l/255/12.92:Math.pow((l/255+.055)/1.055,2.4);return .2126*r(s[0])+.7152*r(s[1])+.0722*r(s[2])},a=n;for(let s=0;s<=.9&&1.05/(i(a)+.05)<4.5;s+=.03)a=n.map(r=>Math.round(r*(1-s)));return"#"+a.map(s=>s.toString(16).padStart(2,"0")).join("")}function me(e,t){let n=window.visualViewport;if(!n)return;let i=(l,h)=>e.style.setProperty(l,Math.round(h)+"px"),a=!1,s=()=>{a=!1;let l=t.getBoundingClientRect();i("--silc-vv-right",Math.max(0,l.left-(n.offsetLeft+n.width))),i("--silc-vv-bottom",Math.max(0,l.top-(n.offsetTop+n.height))),i("--silc-vv-left",Math.max(0,n.offsetLeft)),i("--silc-vv-top",Math.max(0,n.offsetTop)),i("--silc-vv-width",n.width),i("--silc-vv-height",n.height)},r=()=>{a||(a=!0,window.requestAnimationFrame(s))};s(),n.addEventListener("resize",r),n.addEventListener("scroll",r),window.addEventListener("resize",r),window.addEventListener("load",r),typeof ResizeObserver=="function"&&new ResizeObserver(r).observe(document.documentElement)}function se(e){if(document.getElementById("silc-widget-host"))return;F=!p.filter("storage",!0,e),te(e);let t=document.createElement("div");t.id="silc-widget-host";let n=t.attachShadow({mode:"open"}),i=document.createElement("style");i.textContent=G;let a=String(e.settings["widget.accent"]||"#F85112");t.style.setProperty("--silc-accent",a),t.style.setProperty("--silc-accent-ink",fe(a)),t.style.setProperty("--silc-head",String(e.settings["widget.header"]||"#10243D")),n.appendChild(i),e.settings["widget.position"]==="left"&&t.setAttribute("data-position","left");let s=String(e.settings["widget.launcher_label"]||"").trim(),r=document.createElement("button");if(r.className=s?"launcher has-label":"launcher",r.type="button",r.setAttribute("aria-label",T("Open the chat","sales-igniter-live-chat-ai-chatbot-lite")),r.setAttribute("aria-expanded","false"),r.innerHTML='<svg class="i-chat" aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 1 1 16.1-3.8z"/></svg><svg class="i-close" aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg><span class="badge" hidden></span>',s){let o=document.createElement("span");o.className="l-text",o.textContent=s,r.appendChild(o)}let l=p.filter("launcher",null,e);l||n.appendChild(r);let h=document.createElement("span");h.className="vp",h.setAttribute("aria-hidden","true"),n.appendChild(h),document.body.appendChild(t),me(t,h);let q=r.querySelector(".badge"),g=null,le=()=>(g||(g=document.createElement("div"),g.hidden=!0,n.insertBefore(g,l?h:r)),g),d=parseInt(k(U)||"0",10)||0,b=0,f=!0,m={launcher:l||r,setBadge(o){if(d=Math.max(0,o),String(d)!==(k(U)||"0")&&D(U,String(d)),l){l.badge(d);return}q.hidden=d===0,q.textContent=d>9?"9+":String(d),r.setAttribute("aria-label",d?ie(re("Open the chat (%d new)","Open the chat (%d new)",d,"sales-igniter-live-chat-ai-chatbot-lite"),d):T("Open the chat","sales-igniter-live-chat-ai-chatbot-lite"))},setOpen(o){t.classList.toggle("is-open",o),o&&g&&(g.hidden=!0),l?l.expanded(o):r.setAttribute("aria-expanded",o?"true":"false"),o&&!l?r.setAttribute("aria-label",T("Close the chat","sales-igniter-live-chat-ai-chatbot-lite")):o||m.setBadge(d)},stopPolling(){f=!1,window.clearTimeout(b)},privacy:()=>{let o=String(e.consent||"auto"),c=J();return{banner:X(o,c),declined:_(o,c),agreed:Z(o,c),terms:H(c)}},recheck:()=>p.run("termsChanged"),hooks:p,transport:v};m.setBadge(d);let A=-1,y=!1,I=!1,M=Date.now(),$=Math.max(2,Number(e.settings["realtime.poll_idle_seconds"])||10)*1e3,x=()=>{let o=j();if(!f||o.length===0){y=!1;return}if(y=!0,document.visibilityState==="hidden"){b=window.setTimeout(x,$);return}I=!0,v.send(ge(A,o),{credentials:v.credentials(),headers:v.headers()}).then(c=>c.ok?c.json():null).then(c=>{if(!c||!f)return;let u=0,E=A>=0?c.events||[]:[];E.forEach(R=>{R.type==="message.created"&&R.payload.author!=="contact"&&R.payload.audience==="public"&&u++}),E.length&&(M=Date.now()),u&&m.setBadge(d+u),A=Number(c.cursor)||0}).catch(()=>{}).then(()=>{I=!1,f&&(window.clearTimeout(b),b=window.setTimeout(x,ee($,Date.now()-M)))})};document.addEventListener("visibilitychange",()=>{document.visibilityState!=="hidden"&&f&&y&&!I&&(M=Date.now(),window.clearTimeout(b),x())}),x();let B=!1,P=()=>{let o=C();if(o&&o.mount){o.mount(n,e,t,m);return}if(B)return;B=!0,t.classList.add("is-loading");let c=document.createElement("script");c.src=e.chatUrl,c.async=!0,c.onload=()=>{t.classList.remove("is-loading");let u=C();u&&u.mount&&u.mount(n,e,t,m)},c.onerror=()=>{B=!1,t.classList.remove("is-loading"),p.run("chatFailed")},document.head.appendChild(c)};r.addEventListener("click",P),O=()=>{t.classList.contains("is-open")||(l&&l.opening&&l.opening(),P())},z&&(z=!1,O()),p.run("started",{cfg:e,root:n,host:t,launcher:l?null:r,card:le,api:m,open:P,watched:j,watch(o){let c=j(),u=o.filter(E=>c.indexOf(E)<0);if(!u.length)return;D(ae,JSON.stringify([...u.slice().reverse(),...c].slice(0,5)));let S=C();S&&S.refresh?S.refresh():!y&&f&&x()},unread:()=>d,chatLoaded:()=>!!C(),load:k,save:D})}var we=()=>window.matchMedia("(max-width: 600px)").matches;function oe(e){p.run("ready",e);let t=e.settings["widget.enabled"]!==!1&&!(e.settings["widget.phones"]===!1&&we());p.filter("enabled",t,e)&&(document.readyState==="loading"?document.addEventListener("DOMContentLoaded",()=>se(e)):se(e))}if(w){(window.silcExtras||[]).forEach(t=>{try{t({boot:w,hooks:p,transport:v})}catch{}});let e=p.filter("hold",null,w);e?L=()=>void e().then(oe):oe(w)}})();
