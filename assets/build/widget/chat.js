"use strict";(()=>{var qe,U,jt,vi,he,Wt,Vt,Gt,ct,Ie,Me,Kt,pt,ut,dt,xi,Ne={},Ue=[],yi=/acit|ex(?:s|g|n|p|$)|rph|grid|ows|mnc|ntw|ine[ch]|zoo|^ord|itera/i,Fe=Array.isArray;function ue(e,t){for(var n in t)e[n]=t[n];return e}function ft(e){e&&e.parentNode&&e.parentNode.removeChild(e)}function wi(e,t,n){var i,r,o,u={};for(o in t)o=="key"?i=t[o]:o=="ref"?r=t[o]:u[o]=t[o];if(arguments.length>2&&(u.children=arguments.length>3?qe.call(arguments,2):n),typeof e=="function"&&e.defaultProps!=null)for(o in e.defaultProps)u[o]===void 0&&(u[o]=e.defaultProps[o]);return ze(e,u,i,r,null)}function ze(e,t,n,i,r){var o={type:e,props:t,key:n,ref:i,__k:null,__:null,__b:0,__e:null,__c:null,constructor:void 0,__v:r==null?++jt:r,__i:-1,__u:0};return r==null&&U.vnode!=null&&U.vnode(o),o}function G(e){return e.children}function Be(e,t){this.props=e,this.context=t}function _e(e,t){if(t==null)return e.__?_e(e.__,e.__i+1):null;for(var n;t<e.__k.length;t++)if((n=e.__k[t])!=null&&n.__e!=null)return n.__e;return typeof e.type=="function"?_e(e):null}function ki(e){if(e.__P&&e.__d){var t=e.__v,n=t.__e,i=[],r=[],o=ue({},t);o.__v=t.__v+1,U.vnode&&U.vnode(o),ht(e.__P,o,t,e.__n,e.__P.namespaceURI,32&t.__u?[n]:null,i,n==null?_e(t):n,!!(32&t.__u),r),o.__v=t.__v,o.__.__k[o.__i]=o,Xt(i,o,r),t.__e=t.__=null,o.__e!=n&&Yt(o)}}function Yt(e){if((e=e.__)!=null&&e.__c!=null)return e.__e=e.__c.base=null,e.__k.some(function(t){if(t!=null&&t.__e!=null)return e.__e=e.__c.base=t.__e}),Yt(e)}function qt(e){(!e.__d&&(e.__d=!0)&&he.push(e)&&!We.__r++||Wt!=U.debounceRendering)&&((Wt=U.debounceRendering)||Vt)(We)}function We(){try{for(var e,t=1;he.length;)he.length>t&&he.sort(Gt),e=he.shift(),t=he.length,ki(e)}finally{he.length=We.__r=0}}function Jt(e,t,n,i,r,o,u,l,f,d,g){var w,c,m,S,x,T,A=i&&i.__k||Ue,k=t.length;for(f=Si(n,t,A,f,k),w=0;w<k;w++)(m=n.__k[w])!=null&&(c=m.__i!=-1&&A[m.__i]||Ne,m.__i=w,T=ht(e,m,c,r,o,u,l,f,d,g),S=m.__e,m.ref&&c.ref!=m.ref&&(c.ref&&gt(c.ref,null,m),g.push(m.ref,m.__c||S,m)),x==null&&S!=null&&(x=S),4&m.__u?(f=Zt(m,f,e),c.__e&&(c.__e=null)):typeof m.type=="function"&&T!==void 0?f=T:S&&(f=S.nextSibling),m.__u&=-7);return n.__e=x,f}function Si(e,t,n,i,r){var o,u,l,f,d,g=n.length,w=g,c=0;for(e.__k=new Array(r),o=0;o<r;o++)(u=t[o])!=null&&typeof u!="boolean"&&typeof u!="function"?(typeof u=="string"||typeof u=="number"||typeof u=="bigint"||u.constructor==String?u=e.__k[o]=ze(null,u,null,null,null):Fe(u)?u=e.__k[o]=ze(G,{children:u},null,null,null):u.constructor===void 0&&u.__b>0?u=e.__k[o]=ze(u.type,u.props,u.key,u.ref?u.ref:null,u.__v):e.__k[o]=u,f=o+c,u.__=e,u.__b=e.__b+1,l=null,(d=u.__i=Ci(u,n,f,w))!=-1&&(w--,(l=n[d])&&(l.__u|=2)),l==null||l.__v==null?(d==-1&&(r>g?c--:r<g&&c++),typeof u.type!="function"&&(u.__u|=4)):d!=f&&(d==f-1?c--:d==f+1?c++:(d>f?c--:c++,u.__u|=4))):e.__k[o]=null;if(w)for(o=0;o<g;o++)(l=n[o])!=null&&(2&l.__u)==0&&(l.__e==i&&(i=_e(l)),tn(l,l));return i}function Zt(e,t,n){var i,r;if(typeof e.type=="function"){for(i=e.__k,r=0;i&&r<i.length;r++)i[r]&&(i[r].__=e,t=Zt(i[r],t,n));return t}e.__e!=t&&(t&&e.type&&!t.parentNode&&(t=_e(e)),t=n.insertBefore(e.__e,t||null));do t=t&&t.nextSibling;while(t!=null&&t.nodeType==8);return t}function Ci(e,t,n,i){var r,o,u,l=e.key,f=e.type,d=t[n],g=d!=null&&(2&d.__u)==0;if(d===null&&l==null||g&&l==d.key&&f==d.type)return n;if(i>(g?1:0)){for(r=n-1,o=n+1;r>=0||o<t.length;)if((d=t[u=r>=0?r--:o++])!=null&&(2&d.__u)==0&&l==d.key&&f==d.type)return u}return-1}function Ft(e,t,n){t[0]=="-"?e.setProperty(t,n==null?"":n):e[t]=n==null?"":typeof n!="number"||yi.test(t)?n:n+"px"}function Oe(e,t,n,i,r){var o,u;e:if(t=="style")if(typeof n=="string")e.style.cssText=n;else{if(typeof i=="string"&&(e.style.cssText=i=""),i)for(t in i)n&&t in n||Ft(e.style,t,"");if(n)for(t in n)i&&n[t]==i[t]||Ft(e.style,t,n[t])}else if(t[0]=="o"&&t[1]=="n")o=t!=(t=t.replace(Kt,"$1")),u=t.toLowerCase(),t=u in e||t=="onFocusOut"||t=="onFocusIn"?u.slice(2):t.slice(2),e.l||(e.l={}),e.l[t+o]=n,n?i?n[Me]=i[Me]:(n[Me]=pt,e.addEventListener(t,o?dt:ut,o)):e.removeEventListener(t,o?dt:ut,o);else{if(r=="http://www.w3.org/2000/svg")t=t.replace(/xlink(H|:h)/,"h").replace(/sName$/,"s");else if(t!="width"&&t!="height"&&t!="href"&&t!="list"&&t!="form"&&t!="tabIndex"&&t!="download"&&t!="rowSpan"&&t!="colSpan"&&t!="role"&&t!="popover"&&t in e)try{e[t]=n==null?"":n;break e}catch{}typeof n=="function"||(n==null||n===!1&&t[4]!="-"?e.removeAttribute(t):e.setAttribute(t,t=="popover"&&n==1?"":n))}}function $t(e){return function(t){if(this.l){var n=this.l[t.type+e];if(t[Ie]==null)t[Ie]=pt++;else if(t[Ie]<n[Me])return;return n(U.event?U.event(t):t)}}}function ht(e,t,n,i,r,o,u,l,f,d){var g,w,c,m,S,x,T,A,k,B,O,b,E,L,I,N,H=t.type;if(t.constructor!==void 0)return null;128&n.__u&&(f=!!(32&n.__u),o=[l=t.__e=n.__e]),(g=U.__b)&&g(t);e:if(typeof H=="function"){w=u.length;try{if(k=t.props,B=H.prototype&&H.prototype.render,O=(g=H.contextType)&&i[g.__c],b=g?O?O.props.value:g.__:i,n.__c?A=(c=t.__c=n.__c).__=c.__E:(B?t.__c=c=new H(k,b):(t.__c=c=new Be(k,b),c.constructor=H,c.render=Ei),O&&O.sub(c),c.state||(c.state={}),c.__n=i,m=c.__d=!0,c.__h=[],c._sb=[]),B&&c.__s==null&&(c.__s=c.state),B&&H.getDerivedStateFromProps!=null&&(c.__s==c.state&&(c.__s=ue({},c.__s)),ue(c.__s,H.getDerivedStateFromProps(k,c.__s))),S=c.props,x=c.state,c.__v=t,m)B&&H.getDerivedStateFromProps==null&&c.componentWillMount!=null&&c.componentWillMount(),B&&c.componentDidMount!=null&&c.__h.push(c.componentDidMount);else{if(B&&H.getDerivedStateFromProps==null&&k!==S&&c.componentWillReceiveProps!=null&&c.componentWillReceiveProps(k,b),t.__v==n.__v||!c.__e&&c.shouldComponentUpdate!=null&&c.shouldComponentUpdate(k,c.__s,b)===!1){t.__v!=n.__v&&(c.props=k,c.state=c.__s,c.__d=!1),t.__e=n.__e,t.__k=n.__k,t.__k.some(function(K){K&&(K.__=t)}),Ue.push.apply(c.__h,c._sb),c._sb=[],c.__h.length&&u.push(c),l=_e(n);break e}c.componentWillUpdate!=null&&c.componentWillUpdate(k,c.__s,b),B&&c.componentDidUpdate!=null&&c.__h.push(function(){c.componentDidUpdate(S,x,T)})}if(c.context=b,c.props=k,c.__P=e,c.__e=!1,E=U.__r,L=0,B)c.state=c.__s,c.__d=!1,E&&E(t),g=c.render(c.props,c.state,c.context),Ue.push.apply(c.__h,c._sb),c._sb=[];else do c.__d=!1,E&&E(t),g=c.render(c.props,c.state,c.context),c.state=c.__s;while(c.__d&&++L<25);c.state=c.__s,c.getChildContext!=null&&(i=ue(ue({},i),c.getChildContext())),B&&!m&&c.getSnapshotBeforeUpdate!=null&&(T=c.getSnapshotBeforeUpdate(S,x)),I=g!=null&&g.type===G&&g.key==null?en(g.props.children):g,l=Jt(e,Fe(I)?I:[I],t,n,i,r,o,u,l,f,d),c.base=t.__e,t.__u&=-161,c.__h.length&&u.push(c),A&&(c.__E=c.__=null)}catch(K){if(u.length=w,t.__v=null,f||o!=null){if(K.then){for(t.__u|=f?160:128;l&&l.nodeType==8&&l.nextSibling;)l=l.nextSibling;o!=null&&(o[o.indexOf(l)]=null),t.__e=l}else if(o!=null)for(N=o.length;N--;)ft(o[N])}else t.__e=n.__e;t.__k==null&&(t.__k=n.__k||[]),K.then||Qt(t),U.__e(K,t,n)}}else o==null&&t.__v==n.__v?(t.__k=n.__k,t.__e=n.__e):l=t.__e=Ti(n.__e,t,n,i,r,o,u,f,d);return(g=U.diffed)&&g(t),128&t.__u?void 0:l}function Qt(e){e&&(e.__c&&(e.__c.__e=!0),e.__k&&e.__k.some(Qt))}function Xt(e,t,n){for(var i=0;i<n.length;i++)gt(n[i],n[++i],n[++i]);U.__c&&U.__c(t,e),e.some(function(r){try{e=r.__h,r.__h=[],e.some(function(o){o.call(r)})}catch(o){U.__e(o,r.__v)}})}function en(e){return typeof e!="object"||e==null||e.__b>0?e:Fe(e)?e.map(en):e.constructor!==void 0?null:ue({},e)}function Ti(e,t,n,i,r,o,u,l,f){var d,g,w,c,m,S,x,T=n.props||Ne,A=t.props,k=t.type;if(k=="svg"?r="http://www.w3.org/2000/svg":k=="math"?r="http://www.w3.org/1998/Math/MathML":r||(r="http://www.w3.org/1999/xhtml"),o!=null){for(d=0;d<o.length;d++)if((m=o[d])&&"setAttribute"in m==!!k&&(k?m.localName==k:m.nodeType==3)){e=m,o[d]=null;break}}if(e==null){if(k==null)return document.createTextNode(A);e=document.createElementNS(r,k,A.is&&A),l&&(U.__m&&U.__m(t,o),l=!1),o=null}if(k==null)T===A||l&&e.data==A||(e.data=A);else{if(o=k=="textarea"&&A.defaultValue!=null?null:o&&qe.call(e.childNodes),!l&&o!=null)for(T={},d=0;d<e.attributes.length;d++)T[(m=e.attributes[d]).name]=m.value;for(d in T)m=T[d],d=="dangerouslySetInnerHTML"?w=m:d=="children"||d in A||d=="value"&&"defaultValue"in A||d=="checked"&&"defaultChecked"in A||Oe(e,d,null,m,r);for(d in A)m=A[d],d=="children"?c=m:d=="dangerouslySetInnerHTML"?g=m:d=="value"?S=m:d=="checked"?x=m:l&&typeof m!="function"||T[d]===m||Oe(e,d,m,T[d],r);if(g)l||w&&(g.__html==w.__html||g.__html==e.innerHTML)||(e.innerHTML=g.__html),t.__k=[];else if(w&&(e.innerHTML=""),Jt(t.type=="template"?e.content:e,Fe(c)?c:[c],t,n,i,k=="foreignObject"?"http://www.w3.org/1999/xhtml":r,o,u,o?o[0]:n.__k&&_e(n,0),l,f),o!=null)for(d=o.length;d--;)ft(o[d]);l&&k!="textarea"||(d="value",k=="progress"&&S==null?e.removeAttribute("value"):S!=null&&(S!==e[d]||k=="progress"&&!S||k=="option"&&S!=T[d])&&Oe(e,d,S,T[d],r),d="checked",x!=null&&x!=e[d]&&Oe(e,d,x,T[d],r))}return e}function gt(e,t,n){try{if(typeof e=="function"){var i=typeof e.__u=="function";i&&e.__u(),i&&t==null||(e.__u=e(t))}else e.current=t}catch(r){U.__e(r,n)}}function tn(e,t,n){var i,r;if(U.unmount&&U.unmount(e),(i=e.ref)&&(i.current&&i.current!=e.__e||gt(i,null,t)),(i=e.__c)!=null){if(i.componentWillUnmount)try{i.componentWillUnmount()}catch(o){U.__e(o,t)}i.base=i.__P=i.__n=null}if(i=e.__k)for(r=0;r<i.length;r++)i[r]&&tn(i[r],t,n||typeof e.type!="function");n||ft(e.__e),e.__c=e.__=e.__e=void 0}function Ei(e,t,n){return this.constructor(e,n)}function nn(e,t,n){var i,r,o,u;t==document&&(t=document.documentElement),U.__&&U.__(e,t),r=(i=typeof n=="function")?null:n&&n.__k||t.__k,o=[],u=[],ht(t,e=(!i&&n||t).__k=wi(G,null,[e]),r||Ne,Ne,t.namespaceURI,!i&&n?[n]:r?null:t.firstChild?qe.call(t.childNodes):null,o,!i&&n?n:r?r.__e:t.firstChild,i,u),Xt(o,e,u),e.props.children=null}qe=Ue.slice,U={__e:function(e,t,n,i){for(var r,o,u;t=t.__;)if((r=t.__c)&&!r.__)try{if((o=r.constructor)&&o.getDerivedStateFromError!=null&&(r.setState(o.getDerivedStateFromError(e)),u=r.__d),r.componentDidCatch!=null&&(r.componentDidCatch(e,i||{}),u=r.__d),u)return r.__E=r}catch(l){e=l}throw e}},jt=0,vi=function(e){return e!=null&&e.constructor===void 0},Be.prototype.setState=function(e,t){var n;n=this.__s!=null&&this.__s!=this.state?this.__s:this.__s=ue({},this.state),typeof e=="function"&&(e=e(ue({},n),this.props)),e&&ue(n,e),e!=null&&this.__v&&(t&&this._sb.push(t),qt(this))},Be.prototype.forceUpdate=function(e){this.__v&&(this.__e=!0,e&&this.__h.push(e),qt(this))},Be.prototype.render=G,he=[],Vt=typeof Promise=="function"?Promise.prototype.then.bind(Promise.resolve()):setTimeout,Gt=function(e,t){return e.__v.__b-t.__v.__b},We.__r=0,ct=Math.random().toString(8),Ie="__d"+ct,Me="__a"+ct,Kt=/(PointerCapture)$|Capture$/i,pt=0,ut=$t(!1),dt=$t(!0),xi=0;var Mi=0;function a(e,t,n,i,r,o){t||(t={});var u,l,f=t;if("ref"in f)for(l in f={},t)l=="ref"?u=t[l]:f[l]=t[l];var d={type:e,props:f,key:n,ref:u,__k:null,__:null,__b:0,__e:null,__c:null,constructor:void 0,__v:--Mi,__i:-1,__u:0,__source:r,__self:o};if(typeof e=="function"&&(u=e.defaultProps))for(l in u)f[l]===void 0&&(f[l]=u[l]);return U.vnode&&U.vnode(d),d}var ke,q,mt,an,je=0,pn=[],$=U,rn=$.__b,on=$.__r,sn=$.diffed,ln=$.__c,cn=$.unmount,un=$.__;function Ve(e,t){$.__h&&$.__h(q,e,je||t),je=0;var n=q.__H||(q.__H={__:[],__h:[]});return e>=n.__.length&&n.__.push({}),n.__[e]}function P(e){return je=1,Ai(fn,e)}function Ai(e,t,n){var i=Ve(ke++,2);if(i.t=e,!i.__c&&(i.__=[n?n(t):fn(void 0,t),function(l){var f=i.__N?i.__N[0]:i.__[0],d=i.t(f,l);f!==d&&(i.__N=[d,i.__[1]],i.__c.setState({}))}],i.__c=q,!q.__f)){var r=function(l,f,d){if(!i.__c.__H)return!0;var g=!1,w=i.__c.props!==l;if(i.__c.__H.__.some(function(m){if(m.__N){g=!0;var S=m.__[0];m.__=m.__N,m.__N=void 0,S!==m.__[0]&&(w=!0)}}),o){var c=o.call(this,l,f,d);return g?c||w:c}return!g||w};q.__f=!0;var o=q.shouldComponentUpdate,u=q.componentWillUpdate;q.componentWillUpdate=function(l,f,d){if(this.__e){var g=o;o=void 0,r(l,f,d),o=g}u&&u.call(this,l,f,d)},q.shouldComponentUpdate=r}return i.__N||i.__}function J(e,t){var n=Ve(ke++,3);!$.__s&&_t(n.__H,t)&&(n.__=e,n.u=t,q.__H.__h.push(n))}function Ae(e,t){var n=Ve(ke++,4);!$.__s&&_t(n.__H,t)&&(n.__=e,n.u=t,q.__h.push(n))}function Q(e){return je=5,de(function(){return{current:e}},[])}function de(e,t){var n=Ve(ke++,7);return _t(n.__H,t)&&(n.__=e(),n.__H=t,n.__h=e),n.__}function Pi(){for(var e;e=pn.shift();){var t=e.__H;if(e.__P&&t)try{t.__h.some($e),t.__h.some(bt),t.__h=[]}catch(n){t.__h=[],$.__e(n,e.__v)}}}$.__b=function(e){q=null,rn&&rn(e)},$.__=function(e,t){e&&t.__k&&t.__k.__m&&(e.__m=t.__k.__m),un&&un(e,t)},$.__r=function(e){on&&on(e),ke=0;var t=(q=e.__c).__H;t&&(mt===q?(t.__h=[],q.__h=[],t.__.some(function(n){n.__N&&(n.__=n.__N),n.u=n.__N=void 0})):(t.__h.some($e),t.__h.some(bt),t.__h=[],ke=0)),mt=q},$.diffed=function(e){sn&&sn(e);var t=e.__c;t&&t.__H&&(t.__H.__h.length&&(pn.push(t)!==1&&an===$.requestAnimationFrame||((an=$.requestAnimationFrame)||Li)(Pi)),t.__H.__.some(function(n){n.u&&(n.__H=n.u,n.u=void 0)})),mt=q=null},$.__c=function(e,t){t.some(function(n){try{n.__h.some($e),n.__h=n.__h.filter(function(i){return!i.__||bt(i)})}catch(i){t.some(function(r){r.__h&&(r.__h=[])}),t=[],$.__e(i,n.__v)}}),ln&&ln(e,t)},$.unmount=function(e){cn&&cn(e);var t,n=e.__c;n&&n.__H&&(n.__H.__.some(function(i){try{$e(i)}catch(r){t=r}}),n.__H=void 0,t&&$.__e(t,n.__v))};var dn=typeof requestAnimationFrame=="function";function Li(e){var t,n=function(){clearTimeout(i),dn&&cancelAnimationFrame(t),setTimeout(e)},i=setTimeout(n,35);dn&&(t=requestAnimationFrame(n))}function $e(e){var t=q,n=e.__c;typeof n=="function"&&(e.__c=void 0,n()),q=t}function bt(e){var t=q;e.__c=e.__(),q=t}function _t(e,t){return!e||e.length!==t.length||t.some(function(n,i){return n!==e[i]})}function fn(e,t){return typeof t=="function"?t(e):t}var hn=`/* The chat panel (inside the loader's Shadow DOM; theme CSS can't reach it). Mockup: WidgetDesktop. */
.app {
  --ink: #242424;
  --heading: #111;
  --sub: #5b5f66;
  --line: #e4e9f0;
  --control: #cbd5e1;
  --cool: #f6f8fb;
  --cool2: #eef2f6;
  --green: #157a47;
  --green-tint: #e8f5ee;
  --amber: #965e00;
  --amber-tint: #fdf3e0;
  --blue: #2f6099;
  --blue-tint: #ecf2f9;
  --red: #b3271f;
  --red-tint: #fcedeb;
  --accent: var(--silc-accent, #f85112);
  /* the accent, darkened when white text on it would fall under 4.5:1 (the loader works it out) */
  --accent-ink: var(--silc-accent-ink, #d3450f);
  --head: var(--silc-head, #10243d);
  font: 400 14px/1.45 system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  color: var(--ink);
}
.app *,
.app *::before,
.app *::after {
  box-sizing: border-box;
}
.sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}
.muted {
  color: var(--sub);
  font-weight: 400;
}

/* ---- panel ------------------------------------------------------------------------------------------------------- */
.panel {
  position: fixed;
  right: calc(20px + var(--silc-vv-right, 0px));
  bottom: calc(92px + var(--silc-vv-bottom, 0px));
  width: 370px;
  height: min(620px, calc(var(--silc-vv-height, 100vh) - 112px));
  display: flex;
  flex-direction: column;
  background: #fff;
  border-radius: 16px;
  overflow: hidden;
  box-shadow: 0 18px 50px rgba(16, 36, 61, 0.24), 0 2px 6px rgba(16, 36, 61, 0.08);
}
:host([data-position='left']) .panel {
  right: auto;
  left: calc(20px + var(--silc-vv-left, 0px));
}
.panel[hidden] {
  display: none;
}
@media (max-width: 480px) {
  /* full screen: the part of the page the visitor sees (also above the on-screen keyboard) */
  .panel,
  :host([data-position='left']) .panel {
    top: var(--silc-vv-top, 0px);
    left: var(--silc-vv-left, 0px);
    right: auto;
    bottom: auto;
    width: var(--silc-vv-width, 100%);
    height: var(--silc-vv-height, 100%);
    border-radius: 0;
  }
}
@media (prefers-reduced-motion: no-preference) {
  .panel {
    animation: rise 0.18s ease-out;
  }
  @keyframes rise {
    from {
      opacity: 0;
      transform: translateY(8px);
    }
  }
}

/* ---- header ------------------------------------------------------------------------------------------------------ */
.head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 14px 12px 14px 16px;
  background: var(--head);
  color: #fff;
  flex: none;
}
.head__text {
  display: flex;
  flex-direction: column;
  min-width: 0;
  flex: 1;
}
.head__name {
  font-size: 15px;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.head__status {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  color: #cbd5e1;
  min-height: 17px;
}
.dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  flex: none;
  background: #94a3b8;
}
.dot.green {
  background: #2fbf71;
}
.dot.amber {
  background: #f2b33d;
}
.dot.blue {
  background: #7fb0ea;
}
.team {
  display: flex;
  flex: none;
}
.team .av + .av {
  margin-left: -9px;
}
.av {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 700;
  background: #fef1eb;
  color: #c73e0c;
  flex: none;
}
.av--head {
  width: 30px;
  height: 30px;
  font-size: 11px;
  border: 2px solid var(--head);
}
.av--head.tone1 {
  background: var(--blue-tint);
  color: var(--blue);
}
.av--head.tone2 {
  background: var(--green-tint);
  color: var(--green);
}
.av--sm {
  width: 22px;
  height: 22px;
  font-size: 9px;
}
.av--ai {
  background: var(--blue-tint);
  color: var(--blue);
}

/* ---- buttons ----------------------------------------------------------------------------------------------------- */
.ibtn {
  width: 36px;
  height: 36px;
  border: 0;
  border-radius: 10px;
  background: transparent;
  color: var(--sub);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  flex: none;
  padding: 0;
}
.ibtn:hover {
  background: var(--cool2);
  color: var(--ink);
}
.ibtn.on-head {
  color: #cbd5e1;
}
.ibtn.on-head:hover {
  background: rgba(255, 255, 255, 0.1);
  color: #fff;
}
.ibtn--xs {
  width: 22px;
  height: 22px;
  border-radius: 6px;
}
.btn-p {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 44px;
  padding: 10px 18px;
  border: 0;
  border-radius: 10px;
  background: var(--accent-ink);
  color: #fff;
  font: inherit;
  font-weight: 700;
  font-size: 15px;
  cursor: pointer;
}
.btn-p:hover {
  filter: brightness(0.95);
}
.btn-p[disabled] {
  opacity: 0.6;
  cursor: default;
}
.btn-p.wide {
  width: 100%;
}
.btn-link {
  display: block;
  margin: 10px auto 0;
  border: 0;
  background: none;
  color: var(--sub);
  font: inherit;
  font-weight: 600;
  text-decoration: underline;
  text-underline-offset: 3px;
  cursor: pointer;
  padding: 6px;
}
.app :focus-visible {
  outline: 2px solid var(--blue);
  outline-offset: 2px;
}

/* ---- screens ----------------------------------------------------------------------------------------------------- */
/* the tabs' panels: the chat's screens sit in one, an extra tab renders into the other */
.pane {
  flex: 1;
  min-height: 0;
  display: flex;
  flex-direction: column;
}
.pane[hidden] {
  display: none;
}
.tabs {
  display: flex;
  flex: none;
  padding: 0 8px;
  border-bottom: 1px solid var(--line);
}
.tab {
  flex: 1;
  min-width: 0;
  padding: 11px 6px 9px;
  border: 0;
  border-bottom: 2px solid transparent;
  background: none;
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  color: var(--sub);
  cursor: pointer;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.tab[aria-selected='true'] {
  color: var(--heading);
  border-bottom-color: var(--accent-ink);
}
.body {
  flex: 1;
  overflow-y: auto;
  padding: 20px 18px;
}
.title {
  margin: 0 0 4px;
  font-size: 18px;
  font-weight: 700;
  color: var(--heading);
  line-height: 1.3;
}
.sub {
  margin: 0 0 16px;
  color: var(--sub);
  font-size: 13px;
}
.label {
  margin: 14px 0 8px;
  font-size: 12px;
  font-weight: 700;
  color: var(--sub);
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.field {
  display: block;
  margin-bottom: 12px;
}
.field__label {
  display: block;
  font-size: 13px;
  font-weight: 600;
  margin-bottom: 5px;
  color: var(--ink);
}
.field input,
.field textarea {
  width: 100%;
  border: 1px solid var(--control);
  border-radius: 10px;
  padding: 10px 12px;
  font: inherit;
  color: var(--ink);
  background: #fff;
  resize: vertical;
}
.field input:focus,
.field textarea:focus {
  outline: none;
  border-color: var(--blue);
  box-shadow: 0 0 0 3px var(--blue-tint);
}
.field [aria-invalid='true'] {
  border-color: var(--red);
}
.field__error {
  display: block;
  margin-top: 5px;
  color: var(--red);
  font-size: 12px;
  font-weight: 600;
}
/* a phone number: the country's calling code, then the number (2026-12-08) */
.phone {
  display: flex;
  gap: 6px;
}
.phone .phone__country {
  flex: 0 0 38%;
  min-width: 0;
  max-width: 38%;
  border: 1px solid var(--control);
  border-radius: 10px;
  padding: 10px 6px;
  font: inherit;
  font-size: 13px;
  color: var(--ink);
  background: #fff;
  text-overflow: ellipsis;
}
.phone input {
  flex: 1 1 auto;
  min-width: 0;
}
.phone .phone__country:focus {
  outline: none;
  border-color: var(--blue);
  box-shadow: 0 0 0 3px var(--blue-tint);
}
.field__note {
  display: block;
  margin-top: 5px;
  color: var(--sub);
  font-size: 12px;
}
.check {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 0 12px;
  font-size: 13px;
  font-weight: 600;
  color: var(--ink);
}
.check input {
  width: 16px;
  height: 16px;
  margin: 0;
  accent-color: var(--accent, var(--blue));
}
.card__row {
  display: flex;
  align-items: center;
  gap: 12px;
}
.ibtn.is-on {
  background: rgba(255, 255, 255, 0.18);
}
.privacy {
  margin: 12px 0 0;
  font-size: 12px;
  color: var(--sub);
  text-align: center;
}
.loading {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
}

/* ---- conversation list ------------------------------------------------------------------------------------------- */
.convs {
  list-style: none;
  margin: 0 0 16px;
  padding: 0;
  border: 1px solid var(--line);
  border-radius: 12px;
  overflow: hidden;
}
.convs li + li {
  border-top: 1px solid var(--line);
}
.conv {
  display: flex;
  gap: 10px;
  width: 100%;
  padding: 12px;
  border: 0;
  background: #fff;
  font: inherit;
  text-align: left;
  cursor: pointer;
  color: var(--ink);
}
.conv:hover {
  background: var(--cool);
}
.conv__text {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.conv__line {
  display: flex;
  align-items: center;
  gap: 8px;
  justify-content: space-between;
}
.conv__time {
  font-size: 12px;
  color: var(--sub);
  flex: none;
}
.conv__preview {
  font-size: 13px;
  color: var(--sub);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.unread {
  min-width: 20px;
  height: 20px;
  border-radius: 10px;
  padding: 0 6px;
  background: var(--accent-ink);
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
}
.pill {
  font-size: 11px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--cool2);
  color: var(--sub);
  flex: none;
}

/* ---- messages ---------------------------------------------------------------------------------------------------- */
.msgs {
  flex: 1;
  overflow-y: auto;
  padding: 16px 14px 8px;
  background: #fff;
  display: flex;
  flex-direction: column;
}
.intro {
  padding: 8px 4px 16px;
}
.divider {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 10px 0;
  color: var(--sub);
  font-size: 11px;
  font-weight: 600;
}
.divider::before,
.divider::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--line);
}
.system {
  align-self: center;
  margin: 8px 0;
  padding: 4px 12px;
  border-radius: 999px;
  background: var(--cool2);
  color: var(--sub);
  font-size: 12px;
  text-align: center;
  max-width: 90%;
}
.row {
  display: flex;
  flex-direction: column;
  max-width: 82%;
  margin-top: 3px;
}
.row--start {
  margin-top: 10px;
}
.row--me {
  align-self: flex-end;
  align-items: flex-end;
}
.row--them {
  align-self: flex-start;
  align-items: flex-start;
}
.who {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 600;
  color: var(--sub);
  margin: 0 0 4px 2px;
}
.bubble {
  padding: 9px 13px;
  font-size: 14px;
  line-height: 1.45;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.bubble a {
  color: inherit;
  text-decoration: underline;
  text-underline-offset: 2px;
}
.bubble--me {
  background: var(--head);
  color: #fff;
  border-radius: 14px 14px 4px 14px;
}
.bubble--them {
  background: var(--cool);
  border: 1px solid var(--line);
  border-radius: 14px 14px 14px 4px;
}
.bubble--ai {
  background: var(--blue-tint);
  border: 1px solid #d6e2f0;
  border-radius: 14px 14px 14px 4px;
}
.bubble.is-sending {
  opacity: 0.65;
}
.bubble.is-failed {
  background: var(--red-tint);
  color: var(--red);
  border: 1px solid #f0c4bf;
}
.bubble--typing {
  padding: 11px 14px;
}
.meta {
  font-size: 11px;
  color: var(--sub);
  margin: 3px 4px 0;
  border: 0;
  background: none;
  font-family: inherit;
  padding: 0;
}
.meta--failed {
  color: var(--red);
  font-weight: 600;
  cursor: pointer;
  text-decoration: underline;
}
.files {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin-top: 4px;
}
.row--me .files {
  align-items: flex-end;
}
.thumb img {
  display: block;
  max-width: 220px;
  max-height: 180px;
  border-radius: 10px;
  border: 1px solid var(--line);
}
.file {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fff;
  color: var(--ink);
  text-decoration: none;
  font-size: 13px;
  max-width: 240px;
}
.file__name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-weight: 600;
}
.dots {
  display: inline-flex;
  gap: 4px;
}
.dots i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #94a3b8;
}
@media (prefers-reduced-motion: no-preference) {
  .dots i {
    animation: blink 1.2s infinite ease-in-out;
  }
  .dots i:nth-child(2) {
    animation-delay: 0.15s;
  }
  .dots i:nth-child(3) {
    animation-delay: 0.3s;
  }
  @keyframes blink {
    0%,
    80%,
    100% {
      opacity: 0.3;
    }
    40% {
      opacity: 1;
    }
  }
}
.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 10px 0 2px;
}
.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 34px;
  padding: 6px 12px;
  border: 1px solid var(--control);
  border-radius: 999px;
  background: #fff;
  color: var(--ink);
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}
.chip:hover {
  border-color: var(--head);
}
.chip--strong {
  background: var(--head);
  border-color: var(--head);
  color: #fff;
}
.chip--strong:hover {
  opacity: 0.92;
}
.offer {
  margin: 10px 0 0;
  font-size: 13px;
  color: var(--sub);
}
.sources {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 6px;
  margin-top: 5px;
  max-width: 100%;
  font-size: 12px;
}
.sources__label {
  color: var(--sub);
}
.sources a {
  display: inline-block;
  max-width: 100%;
  padding: 2px 9px;
  border: 1px solid #d6e2f0;
  border-radius: 999px;
  background: #fff;
  color: var(--blue);
  text-decoration: none;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.sources a:hover,
.sources a:focus-visible {
  text-decoration: underline;
}
@media (prefers-reduced-motion: no-preference) {
  .is-streaming::after {
    content: '';
    display: inline-block;
    width: 7px;
    height: 1em;
    margin-left: 2px;
    vertical-align: -2px;
    background: currentColor;
    opacity: 0.35;
    animation: blink 1s steps(2) infinite;
  }
}
.card {
  margin: 12px 0 4px;
  padding: 14px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--cool);
}
.card__text {
  margin: 0 0 10px;
  font-size: 13px;
  color: var(--sub);
}
.card--ok {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  background: var(--green-tint);
  border-color: #cde9d9;
  color: var(--green);
  font-size: 13px;
}
.card--ok > span {
  /* a long email address wraps inside the card instead of running past it */
  min-width: 0;
  overflow-wrap: anywhere;
}
.card--ok > svg {
  flex: none;
  margin-top: 1px;
}
.card--ok strong {
  color: var(--ink);
}
.alert {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 10px 0 2px;
  padding: 6px 6px 6px 12px;
  border-radius: 10px;
  background: var(--red-tint);
  color: var(--red);
  font-size: 13px;
  font-weight: 600;
}
.alert span {
  flex: 1;
}

/* ---- composer ---------------------------------------------------------------------------------------------------- */
.composer {
  flex: none;
  border-top: 1px solid var(--line);
  padding: 8px 10px;
  background: #fff;
}
.composer__row {
  display: flex;
  align-items: flex-end;
  gap: 4px;
}
.composer textarea {
  flex: 1;
  border: 0;
  resize: none;
  font: inherit;
  font-size: 14px;
  line-height: 1.45;
  padding: 8px 6px;
  max-height: 120px;
  color: var(--ink);
  background: transparent;
}
.composer textarea:focus {
  outline: none;
}
.send {
  width: 38px;
  height: 38px;
  border: 0;
  border-radius: 10px;
  background: var(--head);
  color: #fff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  flex: none;
}
.send[disabled] {
  background: var(--cool2);
  color: #94a3b8;
  cursor: default;
}
.pending {
  list-style: none;
  margin: 0 0 6px;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.pending__file {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 4px 3px 10px;
  border: 1px solid var(--line);
  border-radius: 999px;
  font-size: 12px;
  max-width: 100%;
  background: var(--cool);
}
.pending__file.is-failed {
  flex-basis: 100%;
  align-items: flex-start;
  padding: 6px 4px 6px 10px;
  border-radius: 10px;
  color: var(--red);
  background: var(--red-tint);
}
.pending__file.is-failed > svg {
  margin-top: 2px;
  flex: none;
}
.pending__text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  flex: 1;
}
.pending__name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 200px;
}
.is-failed .pending__name {
  max-width: 100%;
  font-weight: 600;
}
.pending__problem {
  white-space: normal;
  line-height: 1.35;
}

/* ---- earlier conversations (emailed code) ------------------------------------------------------------------------ */
.btn-s {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  padding: 10px 18px;
  border: 1px solid var(--control);
  border-radius: 10px;
  background: #fff;
  color: var(--ink);
  font: inherit;
  font-weight: 700;
  font-size: 14px;
  cursor: pointer;
}
.btn-s.wide {
  width: 100%;
}
.btn-s[disabled] {
  opacity: 0.6;
  cursor: default;
}

/* the visitor's rating after a resolved chat */
.rate {
  align-self: stretch;
  margin: 8px 0;
  padding: 12px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fff;
}
.rate__q {
  margin: 0 0 8px;
  font-weight: 600;
  text-align: center;
}
.rate__btns {
  display: flex;
  justify-content: center;
  gap: 8px;
}
.rate__btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 6px 14px;
  border: 1px solid var(--control);
  border-radius: 999px;
  background: #fff;
  color: var(--ink);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}
.rate__btn.is-on {
  border-color: var(--accent-ink);
  color: var(--accent-ink);
}
.rate__btn:focus-visible {
  outline: 2px solid var(--blue);
  outline-offset: 2px;
}
.rate__more {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: 10px;
}
.rate__more textarea {
  width: 100%;
  border: 1px solid var(--control);
  border-radius: 10px;
  padding: 8px 10px;
  font: inherit;
  resize: vertical;
}
.rate__err {
  margin: 8px 0 0;
  color: var(--red, #b3271f);
  font-size: 13px;
}

/* ---- chat terms (2026-10-12): the line, and its dialog inside the panel ---------------------------------------- */
.terms-line {
  margin: 10px 0 0;
  font-size: 12px;
  color: var(--sub);
  text-align: center;
}
.composer .terms-line {
  margin: 2px 4px 6px;
}
.linkish {
  display: inline;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  font-weight: 600;
  text-decoration: underline;
  text-underline-offset: 2px;
  cursor: pointer;
}
.btn-link--small {
  font-size: 12px;
}
.terms-back {
  position: absolute;
  inset: 0;
  z-index: 5;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
  background: rgba(16, 36, 61, 0.45);
}
.terms {
  width: 100%;
  max-height: 100%;
  overflow-y: auto;
  padding: 18px;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 12px 32px rgba(16, 36, 61, 0.28);
}
.terms:focus {
  outline: none;
}
.terms:focus-visible {
  outline: 2px solid var(--blue);
  outline-offset: -2px;
}
.terms__title {
  margin: 0 0 10px;
  font-size: 16px;
  font-weight: 700;
  color: var(--heading);
}
.terms__text {
  font-size: 13px;
  color: var(--ink);
}
.terms__text p {
  margin: 0 0 8px;
}
.terms__text ul,
.terms__text ol {
  margin: 0 0 8px;
  padding-left: 20px;
}
.terms__text a,
.terms__privacy a {
  color: var(--blue);
  text-decoration: underline;
  text-underline-offset: 2px;
}
.terms__privacy {
  margin: 4px 0 10px;
  font-size: 13px;
  font-weight: 600;
}
.terms__state {
  margin: 0 0 12px;
  font-size: 13px;
  color: var(--sub);
}
.terms__state:empty {
  display: none;
}
.terms__state.is-agreed {
  color: var(--green);
  font-weight: 600;
}
.terms__btns {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.terms__btns > button {
  flex: 1 1 120px;
}

/* ---- phone (the panel is full screen) ---------------------------------------------------------------------------- */
/* 16 px fields so iOS Safari doesn't zoom in on focus, and 44 px tap targets (PLAN \xA75.3; QA LC-QA-3, LC-QA-4) */
@media (max-width: 480px) {
  .field input,
  .field textarea,
  .composer textarea,
  .rate__more textarea {
    font-size: 16px;
  }
  .field input {
    min-height: 44px;
  }
  .composer textarea {
    min-height: 44px;
    padding: 10px 6px;
  }
  .ibtn,
  .send {
    width: 44px;
    height: 44px;
  }
  /* the small "remove this file" cross keeps its size in the chip; its hit area grows to 44 px */
  .ibtn--xs {
    position: relative;
    width: 22px;
    height: 22px;
  }
  .ibtn--xs::after {
    content: '';
    position: absolute;
    inset: -11px;
  }
  .btn-link {
    min-height: 44px;
    padding: 10px 12px;
  }
  .chip,
  .rate__btn {
    min-height: 44px;
  }
  /* the chat terms link stays in its sentence, with a 44 px tap target */
  .linkish,
  .terms__privacy a {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    min-width: 44px;
    vertical-align: middle;
  }
  .terms-back {
    align-items: flex-end;
    padding: 12px;
  }
}
`;var gn="silc_ga4";var vt={started:[],lead:[]};function Hi(e){try{let t=e?e.getItem(gn):null,n=t?JSON.parse(t):null;if(n&&Array.isArray(n.started)&&Array.isArray(n.lead))return n}catch{}return vt}function mn(e,t,n){let i=e.store(),r=Hi(i);if(r[t].includes(n)||vt[t].includes(n))return!1;r[t]=[...r[t],n].slice(-50),vt[t]=r[t];try{i&&i.setItem(gn,JSON.stringify(r))}catch{}return!0}function bn(e,t,n){if(e.enabled)try{let i=e.gtag();typeof i=="function"&&i("event",t,n)}catch{}}var _n={};function vn(e){return _n[e]||"launcher"}function xn(e,t,n,i){if(!e.enabled||!mn(e,"started",t))return;_n[t]=n;let r={};Object.keys(i||{}).forEach(o=>{r[o]=i[o].slice(0,100)}),bn(e,"chat_started",{chat_source:n,...r})}function yn(e,t,n){!e.enabled||!mn(e,"lead",t)||bn(e,"chat_lead",{chat_source:n,lead_source:"live_chat"})}function wn(e){return{enabled:e,gtag:()=>window.gtag,store:()=>{try{return window.localStorage}catch{return null}}}}var xt=globalThis;function kn(){return xt.silcI18n||(xt.silcI18n={words:{},plurals:""}),xt.silcI18n}function Sn(e){let t=kn();e&&e.words&&Object.assign(t.words,e.words),e&&e.plurals&&(t.plurals=e.plurals)}function Cn(e){let t=kn().words;return Object.prototype.hasOwnProperty.call(t,e)?t[e]:void 0}function p(e,t){let n=Cn(e);return typeof n=="string"?n:e}function se(e,t,n){let i=Cn(t+""+e);return typeof i=="string"?i:e}function ne(e,...t){let n=0;return e.replace(/%(?:(\d+)\$)?([sdf%])/g,(i,r,o)=>{if(o==="%")return"%";let u=t[r?Number(r)-1:n++];return o==="d"?String(Math.trunc(Number(u))||0):u==null?"":String(u)})}var X=class extends Error{constructor(t,n,i,r){super(i),this.status=t,this.code=n,this.field=r}};function yt(){return document.body.classList.contains("logged-in")}function En(e,t){let n=null,i=()=>n||(!yt()||!e.ajaxUrl?n=Promise.resolve(null):(n=fetch(e.ajaxUrl+"?action=rest-nonce",{credentials:"same-origin"}).then(l=>l.ok?l.text():"").then(l=>/^[0-9a-f]{10}$/.test(l.trim())?l.trim():null).catch(()=>null),n));function r(l,f={}){return t.around(l,d=>o(l,f,d,!1))}async function o(l,f,d,g){let w=t.headers(d),c=await i();c&&(w["X-WP-Nonce"]=c);let m;f.form?m=f.form:f.body!==void 0&&(w["Content-Type"]="application/json",m=JSON.stringify(f.body));let S;try{S=await t.send(l,{method:f.method||(m!==void 0?"POST":"GET"),credentials:t.credentials(),headers:w,body:m,signal:f.signal})}catch(T){throw T instanceof DOMException&&T.name==="AbortError"?T:new X(0,"offline",p("No connection. Check your internet and try again.","sales-igniter-live-chat-ai-chatbot-lite"),null)}let x=null;try{x=await S.json()}catch{x=null}if(t.received(S,x),!S.ok){let T=x&&typeof x.code=="string"?x.code:"error";if(T==="rest_cookie_invalid_nonce"&&!g)return n=null,o(l,f,d,!0);let A=x&&typeof x.message=="string"&&x.message?x.message:p("Something went wrong. Please try again.","sales-igniter-live-chat-ai-chatbot-lite"),k=x&&x.data&&typeof x.data.field=="string"?x.data.field:null;throw new X(S.status,T,A,k)}return x}async function u(l,f,d){await t.ready();let g=t.headers({"Content-Type":"application/json",Accept:"text/event-stream"}),w=await i();w&&(g["X-WP-Nonce"]=w);let c;try{c=await t.send(l,{method:"POST",credentials:t.credentials(),headers:g,body:JSON.stringify(f)})}catch{return!1}if(!c.ok)return!1;let m=!1,S=k=>{let B="message",O="";for(let b of k.split(`
`))b.indexOf("event:")===0?B=b.slice(6).trim():b.indexOf("data:")===0&&(O+=b.slice(5).trim());if(O)try{d(B,JSON.parse(O)),m=m||B==="done"}catch{}};if(!(c.headers.get("content-type")||"").includes("text/event-stream")){try{let k=await c.json();if(k&&k.conversation)return d("done",k),!0}catch{return!1}return!1}if(!c.body||typeof TextDecoder=="undefined")return Tn(await c.text(),S),m;let x=c.body.getReader(),T=new TextDecoder,A="";try{for(;;){let{value:k,done:B}=await x.read();if(B)break;A+=T.decode(k,{stream:!0});let O=A.indexOf(`

`);for(;O>=0;)S(A.slice(0,O)),A=A.slice(O+2),O=A.indexOf(`

`)}}catch{return m}return Tn(A,S),m}return{call:r,stream:u}}function Tn(e,t){e.split(`

`).forEach(t)}var Mn=!1;function An(){Mn=!0}function Pn(e,t){if(!Mn)try{t===null?window.localStorage.removeItem(e):window.localStorage.setItem(e,t)}catch{}}function Ln(){let e={};return{on(t,n){(e[t]=e[t]||[]).push(n)},run(t,...n){(e[t]||[]).forEach(i=>i(...n))},filter(t,n,...i){return(e[t]||[]).reduce((r,o)=>o(r,...i),n)}}}function Ri(e,t){let[n,i]=t.replace(/^\//,"").split("?");return e+n+(i?(e.indexOf("?")>=0?"&":"?")+i:"")}function Dn(e){return{headers:t=>Object.assign({"X-SILC":"1"},t),credentials:()=>"same-origin",send:(t,n)=>fetch(Ri(e,t),n),received:()=>{},around:(t,n)=>n({}),ready:()=>Promise.resolve()}}var Oi={close:["M18 6 6 18","m6 6 12 12"],back:["m15 18-6-6 6-6"],clip:["m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"],send:["m22 2-7 20-4-9-9-4z","M22 2 11 13"],mail:["M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z","m22 6-10 7L2 6"],check:["M20 6 9 17l-5-5"],user:["M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2","M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z"],spark:["M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z","M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9z"],plus:["M12 5v14","M5 12h14"],phone:["M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"],file:["M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z","M14 2v6h6"],good:["M7 10v11","M15 5.9 14 10h5.8a2 2 0 0 1 2 2.3l-1.4 7A2 2 0 0 1 18.5 21H4a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h3l4-8a3 3 0 0 1 4 3.9z"],bad:["M17 14V3","M9 18.1 10 14H4.2a2 2 0 0 1-2-2.3l1.4-7A2 2 0 0 1 5.5 3H20a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1h-3l-4 8a3 3 0 0 1-4-3.9z"]};function j({name:e,size:t=18,width:n=1.9}){return a("svg",{"aria-hidden":"true",width:t,height:t,viewBox:"0 0 24 24",fill:"none",stroke:"currentColor","stroke-width":n,"stroke-linecap":"round","stroke-linejoin":"round",children:(Oi[e]||[]).map(i=>a("path",{d:i},i))})}function Hn(e,t){let n=t>=3e5?3:t>=12e4?2:1;return Math.max(e,Math.min(e*n,3e4))}function Rn(e){return!e.hasConversation||!(e.offline||e.replyLater)?null:e.email?"saved":e.askEmail?"ask":null}function On(e){return e?"away":"later"}var Ii="US1 CA1 AG1 AI1 AS1 BB1 BM1 BS1 DM1 DO1 GD1 GU1 JM1 KN1 KY1 LC1 MP1 MS1 PR1 SX1 TC1 TT1 VC1 VG1 VI1 RU7 KZ7 EG20 ZA27 GR30 NL31 BE32 FR33 ES34 HU36 IT39 VA39 RO40 CH41 AT43 GB44 GG44 IM44 JE44 DK45 SE46 NO47 SJ47 PL48 DE49 PE51 MX52 CU53 AR54 BR55 CL56 CO57 VE58 MY60 AU61 CX61 CC61 ID62 PH63 NZ64 SG65 TH66 JP81 KR82 VN84 CN86 TR90 IN91 PK92 AF93 LK94 MM95 IR98 SS211 MA212 EH212 DZ213 TN216 LY218 GM220 SN221 MR222 ML223 GN224 CI225 BF226 NE227 TG228 BJ229 MU230 LR231 SL232 GH233 NG234 TD235 CF236 CM237 CV238 ST239 GQ240 GA241 CG242 CD243 AO244 GW245 IO246 SC248 SD249 RW250 ET251 SO252 DJ253 KE254 TZ255 UG256 BI257 MZ258 ZM260 MG261 RE262 YT262 ZW263 NA264 MW265 LS266 BW267 SZ268 KM269 SH290 ER291 AW297 FO298 GL299 GI350 PT351 LU352 IE353 IS354 AL355 MT356 CY357 FI358 AX358 BG359 LT370 LV371 EE372 MD373 AM374 BY375 AD376 MC377 SM378 UA380 RS381 ME382 XK383 HR385 SI386 BA387 MK389 CZ420 SK421 LI423 FK500 BZ501 GT502 SV503 HN504 NI505 CR506 PA507 PM508 HT509 GP590 BL590 MF590 BO591 GY592 EC593 GF594 PY595 MQ596 SR597 UY598 CW599 BQ599 TL670 NF672 BN673 NR674 PG675 TO676 SB677 VU678 FJ679 PW680 WF681 CK682 NU683 WS685 KI686 NC687 TV688 PF689 TK690 FM691 MH692 KP850 HK852 MO853 KH855 LA856 BD880 TW886 MV960 LB961 JO962 SY963 IQ964 KW965 SA966 YE967 OM968 PS970 AE971 IL972 BH973 QA974 BT975 MN976 NP977 TJ992 TM993 AZ994 GE995 KG996 UZ998",zi=["IT","VA","SM"],Ge=null;function Ke(){return Ge||(Ge={},Ii.split(" ").forEach(e=>{Ge[e.slice(0,2)]=e.slice(2)})),Ge}function In(e){if(!/^[1-9][0-9]{6,14}$/.test(e))return!1;let t=Ke();for(let n=1;n<=3;n++){let i=e.slice(0,n);if(Object.keys(t).some(r=>t[r]===i))return e.length-n>=4}return!1}function Pe(e,t){let n=e.trim();if(!n||n.length>40||!/^\+?[0-9 ().\/-]+$/.test(n))return null;let i=n.replace(/\D/g,"");if(n.charAt(0)==="+"||i.slice(0,2)==="00"){let l=n.charAt(0)==="+"?i:i.slice(2);return In(l)?"+"+l:null}let r=t.toUpperCase(),o=Ke()[r];if(!o)return null;let u=i;return o==="1"&&u.length===11&&u.charAt(0)==="1"||o==="7"&&u.length===11&&u.charAt(0)==="8"?u=u.slice(1):r==="HU"&&u.slice(0,2)==="06"?u=u.slice(2):zi.indexOf(r)<0&&u.charAt(0)==="0"&&(u=u.slice(1)),o==="1"&&u.length!==10?null:In(o+u)?"+"+o+u:null}function zn(e,t,n){let i=Ke(),r="";for(let u of n){let l=/^[a-z]{2,3}[-_]([A-Za-z]{2})\b/.exec(u||"");if(l&&i[l[1].toUpperCase()]){r=l[1].toUpperCase();break}}let o=e&&i[e.toUpperCase()]?e.toUpperCase():"";return(t==="visitor"?r||o:o||r)||"US"}function Bn(e){let t=Ke(),n=null;try{let i=Intl.DisplayNames;n=i?new i([e||"en"],{type:"region"}):null}catch{n=null}return Object.keys(t).map(i=>{let r=i;try{r=n&&n.of(i)||i}catch{r=i}return{value:i,label:r+" (+"+t[i]+")"}}).sort((i,r)=>i.label.localeCompare(r.label))}var Wn=/^[^\s@]+@[^\s@]+\.[^\s@]+$/,Nn=()=>p("Nobody from the team is online right now. Leave your email and your question, and they'll write to you.","sales-igniter-live-chat-ai-chatbot-lite"),qn=()=>p("If you can't check back, leave your email and the team will write to you.","sales-igniter-live-chat-ai-chatbot-lite"),Fn=null;function Bi(e){let t=e.indexOf("%s");return t<0?[e+" ",""]:[e.slice(0,t),e.slice(t+2)]}function Ct(){return{emailNeeded:Nn(),emailHint:p("So the team can write to you","sales-igniter-live-chat-ai-chatbot-lite"),awayText:Nn(),laterText:qn(),emailSaved:Bi(p("The team will write to %s.","sales-igniter-live-chat-ai-chatbot-lite")),emailLabel:p("Your email","sales-igniter-live-chat-ai-chatbot-lite"),emailButton:p("Leave my email","sales-igniter-live-chat-ai-chatbot-lite")}}function $n(e){Fn=e}var le=()=>Fn||Ct();function F(e,t,n){let i=e.settings[t];return i==null?n:i}function jn(e){return e?new Date(e).toLocaleTimeString([],{hour:"2-digit",minute:"2-digit"}):""}function kt(e){if(!e)return"";let t=new Date(e),n=new Date,i=new Date(Date.now()-864e5);return t.toDateString()===n.toDateString()?p("Today","sales-igniter-live-chat-ai-chatbot-lite"):t.toDateString()===i.toDateString()?p("Yesterday","sales-igniter-live-chat-ai-chatbot-lite"):t.toLocaleDateString([],{day:"numeric",month:"short",year:t.getFullYear()===n.getFullYear()?void 0:"numeric"})}function Ni(e){if(!e)return"";let t=Math.max(0,(Date.now()-new Date(e).getTime())/1e3);return t<60?se("now","a moment ago","sales-igniter-live-chat-ai-chatbot-lite"):t<3600?ne(p("%d min","sales-igniter-live-chat-ai-chatbot-lite"),Math.floor(t/60)):t<86400?jn(e):kt(e)}function Ui(e){return e>=1048576?ne(p("%s MB","sales-igniter-live-chat-ai-chatbot-lite"),(e/1048576).toFixed(1)):ne(p("%s KB","sales-igniter-live-chat-ai-chatbot-lite"),Math.max(1,Math.round(e/1024)))}var Wi=/\bhttps?:\/\/[^\s<>"']+/g,St=null;function Vn(e){St=Array.isArray(e)?e.map(t=>String(t).toLowerCase()):null}function wt(e){try{return new URL(e).host.toLowerCase().replace(/^www\./,"")}catch{return""}}function Ye(e,t){if(St===null)return!0;let n=wt(e);return n===""?!1:St.includes(n)||n===wt(location.href)||(t||[]).some(i=>wt(i.url)===n)}function Je({text:e,guard:t}){let n=[],i=0;return e.replace(Wi,(r,o)=>{let u=r,l="";for(;/[.,;:!?)\]]$/.test(u);)l=u.slice(-1)+l,u=u.slice(0,-1);return n.push(e.slice(i,o)),n.push(t&&!t(u)?u:a("a",{href:u,target:"_blank",rel:"noopener noreferrer nofollow",children:u})),n.push(l),i=o+r.length,r}),n.push(e.slice(i)),a(G,{children:n})}function Gn({title:e,convs:t,siteName:n,onOpen:i,onNew:r,extra:o,footer:u}){return a("div",{class:"body body--home",children:[a("h2",{class:"title",children:e}),t.length?a("p",{class:"label",children:p("Your conversations","sales-igniter-live-chat-ai-chatbot-lite")}):null,a("ul",{class:"convs",hidden:!t.length,children:t.map(l=>a("li",{children:a("button",{type:"button",class:"conv",onClick:()=>i(l.id),children:[a("span",{class:"av",children:l.agent?l.agent.initials:(n||"?").slice(0,1).toUpperCase()}),a("span",{class:"conv__text",children:[a("span",{class:"conv__line",children:[a("strong",{children:l.agent?l.agent.name:n}),a("span",{class:"conv__time",children:Ni(l.lastMessageAt)})]}),a("span",{class:"conv__line",children:[a("span",{class:"conv__preview",children:l.preview||ne(p("Conversation %s","sales-igniter-live-chat-ai-chatbot-lite"),l.ref)}),l.unread?a("span",{class:"unread",children:l.unread}):l.status==="resolved"?a("span",{class:"pill",children:se("Closed","conversation status","sales-igniter-live-chat-ai-chatbot-lite")}):null]})]})]})},l.id))}),a("button",{type:"button",class:"btn-p wide",onClick:r,"data-autofocus":!0,children:[a(j,{name:"plus",size:16,width:2.4})," ",p("New conversation","sales-igniter-live-chat-ai-chatbot-lite")]}),o,u]})}function Tt(e){let t=typeof navigator!="undefined"?navigator:null,n=t?t.languages&&t.languages.length?t.languages:[t.language||""]:[];return zn(e.phoneCountry||"",String(F(e,"phone.country","site")),n)}function qi(e){return String(F(e,"prechat.phone","off"))!=="off"||!!F(e,"phone.callback",!1)}function Et({id:e,label:t,country:n,value:i,required:r,error:o,consent:u,onCountry:l,onValue:f}){let d=de(()=>Bn(typeof document!="undefined"&&document.documentElement.lang||"en"),[]);return a("div",{class:"field",children:[a("span",{class:"field__label",id:e+"-label",children:[t,r?"":a("span",{class:"muted",children:[" ",p("(optional)","sales-igniter-live-chat-ai-chatbot-lite")]})]}),a("div",{class:"phone",children:[a("select",{class:"phone__country",value:n,"aria-label":p("Country code","sales-igniter-live-chat-ai-chatbot-lite"),onChange:g=>l(g.currentTarget.value),children:d.map(g=>a("option",{value:g.value,children:g.label},g.value))}),a("input",{type:"tel",value:i,onInput:g=>f(g.currentTarget.value),autocomplete:"tel-national",inputMode:"tel","aria-labelledby":e+"-label","aria-required":r?"true":void 0,"aria-invalid":o?"true":void 0,"aria-describedby":o?e+"-err":u?e+"-note":void 0,maxLength:40})]}),o?a("span",{class:"field__error",id:e+"-err",children:o}):null,u?a("span",{class:"field__note",id:e+"-note",children:u}):null]})}function Fi({cfg:e,contact:t,onPhone:n,onClose:i}){let[r,o]=P(()=>Tt(e)),[u,l]=P(t&&t.phone?t.phone:""),[f,d]=P(!1),[g,w]=P(null),c=Q(null);return J(()=>{c.current&&c.current.scrollIntoView&&c.current.scrollIntoView({block:"nearest"})},[]),a("form",{ref:c,class:"card",noValidate:!0,onSubmit:async m=>{if(m.preventDefault(),!Pe(u,r)){w(p("Please check the phone number.","sales-igniter-live-chat-ai-chatbot-lite"));return}d(!0);let S=await n(u.trim(),r,!1,"");d(!1),w(S),S||i()},children:[a(Et,{id:"silc-phone-card",label:p("Your phone number","sales-igniter-live-chat-ai-chatbot-lite"),country:r,value:u,required:!0,error:g||void 0,consent:String(F(e,"phone.consent_text",""))||void 0,onCountry:o,onValue:l}),a("div",{class:"card__row",children:[a("button",{type:"submit",class:"btn-p",disabled:f,children:p("Save my number","sales-igniter-live-chat-ai-chatbot-lite")}),a("button",{type:"button",class:"btn-link",onClick:i,children:p("Cancel","sales-igniter-live-chat-ai-chatbot-lite")})]})]})}function Kn({cfg:e,status:t,values:n,onStart:i,onSkip:r,extra:o,terms:u}){let[l,f]=P(()=>n.country?n:{...n,country:Tt(e)}),[d,g]=P({}),w=String(F(e,"prechat.name","optional")),c=String(F(e,"prechat.email","required_offline")),m=String(F(e,"prechat.phone","off")),S=!!(t&&t.online),x=w==="required",T=c==="required"||c==="required_offline"&&!S&&!(t&&t.ai),A=m==="required"||m==="required_offline"&&!S&&!(t&&t.ai),k=!!F(e,"prechat.allow_skip",!0)&&!x&&!T&&!A,B=E=>L=>{let I=L.currentTarget.value;f(N=>({...N,[E]:I}))},O=E=>{let L={};return x&&!l.name.trim()&&(L.name=p("Please tell us your name.","sales-igniter-live-chat-ai-chatbot-lite")),l.email.trim()&&!Wn.test(l.email.trim())?L.email=p("Please check the email address.","sales-igniter-live-chat-ai-chatbot-lite"):T&&!l.email.trim()&&(L.email=S?p("Please add your email.","sales-igniter-live-chat-ai-chatbot-lite"):le().emailNeeded),l.phone.trim()&&!Pe(l.phone,l.country)?L.phone=p("Please check the phone number.","sales-igniter-live-chat-ai-chatbot-lite"):A&&!l.phone.trim()&&(L.phone=p("Please add your phone number.","sales-igniter-live-chat-ai-chatbot-lite")),E&&!l.text.trim()&&(L.text=p("Please write your question.","sales-igniter-live-chat-ai-chatbot-lite")),L},b=(E,L,I,N,H,K)=>a("label",{class:"field",children:[a("span",{class:"field__label",children:[L,H?"":a("span",{class:"muted",children:[" ",p("(optional)","sales-igniter-live-chat-ai-chatbot-lite")]})]}),a("input",{type:I,value:l[E],onInput:B(E),placeholder:N,autocomplete:K,"aria-required":H?"true":void 0,"aria-invalid":d[E]?"true":void 0,"aria-describedby":d[E]?`silc-err-${E}`:void 0,maxLength:E==="email"?254:100}),d[E]?a("span",{class:"field__error",id:`silc-err-${E}`,children:d[E]}):null]});return a("form",{class:"body body--prechat",noValidate:!0,onSubmit:E=>{E.preventDefault();let L=O(!0);g(L),Object.keys(L).length||i(l)},children:[a("h2",{class:"title",children:String(F(e,"widget.title",p("Hi, how can we help?","sales-igniter-live-chat-ai-chatbot-lite")))}),a("p",{class:"sub",children:S||t&&t.ai?String(F(e,"widget.reply_time",p("Usually replies in a few minutes","sales-igniter-live-chat-ai-chatbot-lite"))):String(F(e,"widget.away_text",le().awayText))}),w!=="off"?b("name",p("Your name","sales-igniter-live-chat-ai-chatbot-lite"),"text","",x,"name"):null,c!=="off"?b("email",p("Email","sales-igniter-live-chat-ai-chatbot-lite"),"email",le().emailHint,T,"email"):null,m!=="off"?a(Et,{id:"silc-phone",label:p("Phone","sales-igniter-live-chat-ai-chatbot-lite"),country:l.country,value:l.phone,required:A,error:d.phone,consent:String(F(e,"phone.consent_text",""))||void 0,onCountry:E=>f(L=>({...L,country:E})),onValue:E=>f(L=>({...L,phone:E}))}):null,F(e,"prechat.topic",!1)?b("topic",p("What is it about?","sales-igniter-live-chat-ai-chatbot-lite"),"text","",!1,"off"):null,a("label",{class:"field",children:[a("span",{class:"field__label",children:p("Your question","sales-igniter-live-chat-ai-chatbot-lite")}),a("textarea",{rows:3,value:l.text,onInput:B("text"),"aria-invalid":d.text?"true":void 0,"aria-describedby":d.text?"silc-err-text":void 0,"data-autofocus":!0,maxLength:5e3}),d.text?a("span",{class:"field__error",id:"silc-err-text",children:d.text}):null]}),a("button",{type:"submit",class:"btn-p wide",children:p("Start chat","sales-igniter-live-chat-ai-chatbot-lite")}),u,k?a("button",{type:"button",class:"btn-link",onClick:()=>{let E=O(!1);g(E),Object.keys(E).length||r(l)},children:p("Skip, just chat","sales-igniter-live-chat-ai-chatbot-lite")}):null,c!=="off"&&F(e,"prechat.privacy_text","")?a("p",{class:"privacy",children:String(F(e,"prechat.privacy_text",""))}):null,o]})}function Yn({cfg:e,status:t,contact:n,conversation:i,messages:r,typing:o,stream:u,error:l,onDismissError:f,onRetry:d,onHandoff:g,onEmail:w,onPhone:c,phoneOpen:m=!1,onPhoneClose:S,onRate:x,askEmail:T=!0,extra:A=null,bubble:k}){let B=Q(null),O=Q(!0),b=r.reduce((R,V)=>V.author==="contact"&&!V.local&&V.seq>R?V.seq:R,0);Ae(()=>{let R=B.current;R&&O.current&&(R.scrollTop=R.scrollHeight)},[r.length,o,l,i&&i.handler,u&&u.text.length,u&&u.status]);let E=u&&!r.some(R=>R.author==="ai"&&!R.local&&R.seq>u.after)?u:null,L=r.length?r[r.length-1]:null,I=!!(i&&i.offerPerson),N=!!(t&&!t.online&&!t.ai),H="",K="";return a("div",{class:"msgs",ref:B,role:"log","aria-live":"polite","aria-relevant":"additions","aria-label":p("Messages","sales-igniter-live-chat-ai-chatbot-lite"),onScroll:R=>{let V=R.currentTarget;O.current=V.scrollHeight-V.scrollTop-V.clientHeight<60},children:[r.length?null:a("div",{class:"intro",children:[a("h2",{class:"title",children:String(F(e,"widget.title",p("Hi, how can we help?","sales-igniter-live-chat-ai-chatbot-lite")))}),a("p",{class:"sub",children:String(N?F(e,"widget.away_text",le().awayText):F(e,"widget.reply_time",p("Usually replies in a few minutes","sales-igniter-live-chat-ai-chatbot-lite")))})]}),r.map((R,V)=>{let ie=kt(R.at),Y=ie!==H?ie:"";H=ie;let te=r[V+1],Z=Y!==""||K!==R.author+(R.name||"");K=R.author+(R.name||"");let me=!te||te.author+(te.name||"")!==R.author+(R.name||"")||kt(te.at)!==ie;return a(G,{children:[Y?a("div",{class:"divider",children:a("span",{children:Y})}):null,a($i,{m:R,groupStart:Z,groupEnd:me,seen:!!(i&&R.seq===b&&i.seenUpto>=R.seq),onRetry:d,parts:k})]},R.key||R.seq)}),o?a("div",{class:"row row--them",children:a("div",{class:"bubble bubble--them bubble--typing","aria-label":p("Typing","sales-igniter-live-chat-ai-chatbot-lite"),children:a("span",{class:"dots","aria-hidden":"true",children:[a("i",{}),a("i",{}),a("i",{})]})})}):null,E?a("div",{class:`row row--them${!L||L.author!=="ai"?" row--start":""}`,"aria-hidden":"true",children:[!L||L.author!=="ai"?a("span",{class:"who",children:[a("span",{class:"av av--sm av--ai",children:a(j,{name:"spark",size:13})}),p("AI assistant","sales-igniter-live-chat-ai-chatbot-lite")]}):null,E.text?a("div",{class:"bubble bubble--ai is-streaming",children:a(Je,{text:E.text,guard:R=>Ye(R)})}):a("div",{class:"bubble bubble--ai bubble--typing",children:a("span",{class:"dots",children:[a("i",{}),a("i",{}),a("i",{})]})}),E.status?a("span",{class:"meta",children:E.status}):null]}):null,i&&i.handler==="ai"&&i.status!=="resolved"&&!E?a(G,{children:[I?a("p",{class:"offer",children:p("Not what you needed? Someone from the team can take over.","sales-igniter-live-chat-ai-chatbot-lite")}):null,a("div",{class:"chips",children:a("button",{type:"button",class:`chip${I?" chip--strong":""}`,onClick:g,children:[a(j,{name:"user",size:15})," ",p("Talk to a person","sales-igniter-live-chat-ai-chatbot-lite")]})})]}):null,Rn({hasConversation:!!i,offline:N,replyLater:!!(i&&i.replyLater),askEmail:T,email:n&&n.email?n.email:null})?a(ji,{cfg:e,contact:n,conversation:i,onEmail:w,onPhone:c,text:On(N)==="away"?String(F(e,"widget.away_text",le().awayText)):le().laterText||qn()}):null,m&&c&&S?a(Fi,{cfg:e,contact:n,onPhone:c,onClose:S}):null,A,i&&i.status==="resolved"?a("p",{class:"system",children:p("This conversation is closed. Write below to open it again.","sales-igniter-live-chat-ai-chatbot-lite")}):null,i&&i.rating?a("p",{class:"system",children:p("Thanks for rating this chat.","sales-igniter-live-chat-ai-chatbot-lite")}):i&&i.canRate?a(Vi,{question:String(F(e,"csat.question",p("How was this chat?","sales-igniter-live-chat-ai-chatbot-lite"))),onRate:x}):null,l?a("div",{class:"alert",role:"alert",children:[a("span",{children:l}),a("button",{type:"button",class:"ibtn","aria-label":p("Dismiss","sales-igniter-live-chat-ai-chatbot-lite"),onClick:f,children:a(j,{name:"close",size:16})})]}):null]})}function $i({m:e,groupStart:t,groupEnd:n,seen:i,onRetry:r,parts:o}){let u=o&&o.message?o.message(e):null;if(u)return a(G,{children:u});if(e.author==="system")return a("p",{class:"system",children:e.text});let l=e.author==="contact",f=e.attachments||[],d=f.length>0&&f.map(g=>g.name).join(", ")===e.text;return a("div",{class:`row ${l?"row--me":"row--them"}${t?" row--start":""}`,children:[!l&&t?a("span",{class:"who",children:[e.author==="ai"?a("span",{class:"av av--sm av--ai","aria-hidden":"true",children:a(j,{name:"spark",size:13})}):a("span",{class:"av av--sm","aria-hidden":"true",children:e.initials||"?"}),e.name||p("Support","sales-igniter-live-chat-ai-chatbot-lite")]}):null,e.text&&!d?a("div",{class:`bubble ${l?"bubble--me":e.author==="ai"?"bubble--ai":"bubble--them"}${e.local?" is-"+e.local:""}`,children:[o&&o.top?o.top(e):null,a(Je,{text:e.text,guard:e.author==="ai"?g=>Ye(g,e.sources):void 0})]}):null,e.author==="ai"&&e.sources&&e.sources.length?a("div",{class:"sources",children:[a("span",{class:"sources__label",children:p("From our help docs:","sales-igniter-live-chat-ai-chatbot-lite")}),e.sources.map(g=>a("a",{href:g.url,target:"_blank",rel:"noopener",title:g.heading?g.title+" \u203A "+g.heading:g.title,children:g.heading||g.title||g.url},g.url))]}):null,f.length?a("div",{class:"files",children:f.map(g=>g.image?a("a",{href:g.url,target:"_blank",rel:"noopener noreferrer",class:"thumb",children:a("img",{src:g.url,alt:g.name,loading:"lazy"})},g.id):a("a",{href:g.url,target:"_blank",rel:"noopener noreferrer",class:"file",children:[a(j,{name:"file",size:16}),a("span",{class:"file__name",children:g.name}),a("span",{class:"muted",children:Ui(g.bytes)})]},g.id))}):null,e.local==="failed"?a("button",{type:"button",class:"meta meta--failed",onClick:()=>r(e),children:p("Not sent. Try again","sales-igniter-live-chat-ai-chatbot-lite")}):e.local==="sending"?a("span",{class:"meta",children:p("Sending\u2026","sales-igniter-live-chat-ai-chatbot-lite")}):n||i?a("span",{class:"meta",children:[jn(e.at),i?" \xB7 "+se("Seen","message status","sales-igniter-live-chat-ai-chatbot-lite"):""]}):null]})}function ji({cfg:e,contact:t,conversation:n,onEmail:i,onPhone:r,text:o}){let[u,l]=P(""),[f,d]=P(!1),[g,w]=P(null),c=!!r&&!!F(e,"phone.callback",!1),m=!!r&&qi(e),[S,x]=P(()=>Tt(e)),[T,A]=P(t&&t.phone?t.phone:""),[k,B]=P(!1),[O,b]=P(""),[E,L]=P(null),I=!!(t&&t.email),N=n&&n.callback?n.callback:null,H=I?a("div",{class:"card card--ok",role:"status",children:[a(j,{name:"check",size:16,width:2.4}),a("span",{children:[le().emailSaved[0],a("strong",{children:t.email}),le().emailSaved[1]]})]}):null,K=N?a("div",{class:"card card--ok",role:"status",children:[a(j,{name:"phone",size:16}),a("span",{children:N.when?ne(p("The team will call you back at %1$s (best time: %2$s).","sales-igniter-live-chat-ai-chatbot-lite"),N.phone||"",N.when):ne(p("The team will call you back at %s.","sales-igniter-live-chat-ai-chatbot-lite"),N.phone||"")})]}):null;if(I&&(!c||N))return a(G,{children:[H,K]});let R=k&&!N,V=R||I,ie=I||R&&T.trim()!=="";return a(G,{children:[H,K,N&&I?null:a("form",{class:"card",noValidate:!0,onSubmit:async Y=>{Y.preventDefault();let te=u.trim(),Z=!I&&(te?!Wn.test(te):!ie),me=T.trim()!==""&&!Pe(T,S),Ce=V&&T.trim()==="";if(w(Z?p("Please check the email address.","sales-igniter-live-chat-ai-chatbot-lite"):null),L(me?p("Please check the phone number.","sales-igniter-live-chat-ai-chatbot-lite"):Ce?p("Please add your phone number.","sales-igniter-live-chat-ai-chatbot-lite"):null),!(Z||me||Ce)){if(d(!0),!I&&te){let ve=await i(te);if(ve){w(ve),d(!1);return}}r&&T.trim()&&(V||!(t&&t.phone===Pe(T,S)))&&L(await r(T.trim(),S,V&&c,O.trim())),d(!1)}},children:[a("p",{class:"card__text",children:I?p("Rather talk? Leave your number and a good time, and the team will call you back.","sales-igniter-live-chat-ai-chatbot-lite"):o}),I?null:a("label",{class:"field",children:[a("span",{class:"field__label",children:[le().emailLabel,ie?a("span",{class:"muted",children:[" ",p("(optional)","sales-igniter-live-chat-ai-chatbot-lite")]}):""]}),a("input",{type:"email",value:u,onInput:Y=>l(Y.currentTarget.value),autocomplete:"email","aria-invalid":g?"true":void 0,"aria-describedby":g?"silc-err-card":void 0,maxLength:254}),g?a("span",{class:"field__error",id:"silc-err-card",children:g}):null]}),m&&!N?a(Et,{id:"silc-card-phone",label:p("Phone","sales-igniter-live-chat-ai-chatbot-lite"),country:S,value:T,required:V,error:E||void 0,consent:String(F(e,"phone.consent_text",""))||void 0,onCountry:x,onValue:A}):null,c&&!N&&!I?a("label",{class:"check",children:[a("input",{type:"checkbox",checked:k,onChange:Y=>B(Y.currentTarget.checked)})," ",p("Call me back","sales-igniter-live-chat-ai-chatbot-lite")]}):null,c&&!N&&V?a("label",{class:"field",children:[a("span",{class:"field__label",children:[p("Best time to call","sales-igniter-live-chat-ai-chatbot-lite")," ",a("span",{class:"muted",children:p("(optional)","sales-igniter-live-chat-ai-chatbot-lite")})]}),a("input",{type:"text",value:O,onInput:Y=>b(Y.currentTarget.value),placeholder:p("e.g. weekdays after 3pm","sales-igniter-live-chat-ai-chatbot-lite"),maxLength:80})]}):null,a("button",{type:"submit",class:"btn-p wide",disabled:f,children:I||R&&!u.trim()?a(G,{children:[a(j,{name:"phone",size:16})," ",p("Call me back","sales-igniter-live-chat-ai-chatbot-lite")]}):a(G,{children:[a(j,{name:"mail",size:16})," ",le().emailButton]})})]})]})}function Jn({canAttach:e,closed:t,onSend:n,onTyping:i,upload:r,terms:o,parts:u=[]}){let[l,f]=P(""),d=u.map(b=>b({text:l,setText:f,closed:t})),g=d.some(b=>b.block),[w,c]=P([]),m=Q(null),S=Q(null);J(()=>{let b=m.current;b&&(b.style.height="auto",b.style.height=Math.min(b.scrollHeight,120)+"px")},[l]);let T=w.some(b=>b.state==="uploading"),A=w.filter(b=>b.state==="done"&&b.file).map(b=>b.file),k=!l.trim()&&!A.length,B=async()=>{if(k||T||g)return;let b=l.trim();f(""),c([]),d.forEach(L=>L.reset&&L.reset()),!await n(b,A)&&m.current&&m.current.value,m.current&&m.current.focus()},O=b=>{b&&Array.from(b).slice(0,5).forEach(E=>{let L="f"+Date.now()+Math.random().toString(36).slice(2,6);c(I=>[...I,{key:L,name:E.name,state:"uploading"}]),r(E).then(I=>c(N=>N.map(H=>H.key===L?{...H,state:"done",file:I}:H))).catch(I=>c(N=>N.map(H=>H.key===L?{...H,state:"failed",problem:I.message}:H)))})};return a("form",{class:`composer${t?" composer--closed":""}`,onSubmit:b=>{b.preventDefault(),B()},children:[w.length?a("ul",{class:"pending",children:w.map(b=>a("li",{class:`pending__file is-${b.state}`,title:b.name,children:[a(j,{name:"clip",size:14}),a("span",{class:"pending__text",children:[a("span",{class:"pending__name",children:b.name}),b.state==="failed"?a("span",{class:"pending__problem",role:"alert",children:b.problem||p("Upload failed","sales-igniter-live-chat-ai-chatbot-lite")}):null]}),b.state==="uploading"?a("span",{class:"muted",children:"\u2026"}):null,a("button",{type:"button",class:"ibtn ibtn--xs","aria-label":ne(p("Remove %s","sales-igniter-live-chat-ai-chatbot-lite"),b.name),onClick:()=>c(E=>E.filter(L=>L.key!==b.key)),children:a(j,{name:"close",size:13})})]},b.key))}):null,o,d.map(b=>b.node),a("div",{class:"composer__row",children:[e?a(G,{children:[a("button",{type:"button",class:"ibtn","aria-label":p("Attach a file","sales-igniter-live-chat-ai-chatbot-lite"),onClick:()=>S.current&&S.current.click(),children:a(j,{name:"clip",size:19})}),a("input",{ref:S,type:"file",class:"sr",tabIndex:-1,"aria-label":p("Attach a file","sales-igniter-live-chat-ai-chatbot-lite"),multiple:!0,accept:"image/png,image/jpeg,image/gif,image/webp,application/pdf,text/plain,.csv,.doc,.docx,.xls,.xlsx,.zip",onChange:b=>{O(b.currentTarget.files),b.currentTarget.value=""}})]}):null,a("textarea",{ref:m,rows:1,value:l,placeholder:p("Write a message\u2026","sales-igniter-live-chat-ai-chatbot-lite"),"aria-label":p("Message","sales-igniter-live-chat-ai-chatbot-lite"),maxLength:5e3,"data-autofocus":!0,onInput:b=>{let E=b.currentTarget.value;f(E),i(E)},onKeyDown:b=>{b.key==="Enter"&&!b.shiftKey&&!b.isComposing&&(b.preventDefault(),B())},onPaste:b=>{e&&b.clipboardData&&b.clipboardData.files.length&&(b.preventDefault(),O(b.clipboardData.files))}}),d.map(b=>b.tools),a("button",{type:"submit",class:"send","aria-label":se("Send","verb","sales-igniter-live-chat-ai-chatbot-lite"),disabled:k||T||g,children:a(j,{name:"send",size:18})})]})]})}function Vi({question:e,onRate:t}){let[n,i]=P(null),[r,o]=P(""),[u,l]=P(!1),[f,d]=P(null),g=async(w,c)=>{l(!0),d(await t(w,c)),l(!1)};return a("div",{class:"rate",role:"group","aria-label":e,children:[a("p",{class:"rate__q",children:e}),a("div",{class:"rate__btns",children:[a("button",{type:"button",class:`rate__btn${n==="good"?" is-on":""}`,"aria-pressed":n==="good",onClick:()=>i("good"),children:[a(j,{name:"good",size:18})," ",se("Good","chat rating","sales-igniter-live-chat-ai-chatbot-lite")]}),a("button",{type:"button",class:`rate__btn${n==="bad"?" is-on":""}`,"aria-pressed":n==="bad",onClick:()=>i("bad"),children:[a(j,{name:"bad",size:18})," ",se("Bad","chat rating","sales-igniter-live-chat-ai-chatbot-lite")]})]}),n?a("form",{class:"rate__more",onSubmit:w=>{w.preventDefault(),g(n,r.trim())},children:[a("label",{class:"sr",for:"silc-rate-comment",children:p("Anything to add? (optional)","sales-igniter-live-chat-ai-chatbot-lite")}),a("textarea",{id:"silc-rate-comment",rows:2,maxLength:500,placeholder:p("Anything to add? (optional)","sales-igniter-live-chat-ai-chatbot-lite"),value:r,onInput:w=>o(w.target.value)}),a("button",{type:"submit",class:"btn-p",disabled:u,children:u?p("Sending\u2026","sales-igniter-live-chat-ai-chatbot-lite"):se("Send","verb","sales-igniter-live-chat-ai-chatbot-lite")})]}):null,f?a("p",{class:"rate__err",role:"alert",children:f}):null]})}function Zn({terms:e,onOpen:t}){let[n,i]=(e.text.line.indexOf("%s")>=0?e.text.line:"%s").split("%s");return a("p",{class:"terms-line",children:[n,a("button",{type:"button",class:"linkish","aria-haspopup":"dialog",onClick:r=>t(r.currentTarget),children:e.text.link}),i]})}function Un(e,t){return e.replace("%s",t)}function Qn({terms:e,privacy:t,busy:n,error:i,onAgree:r,onWithdraw:o,onClose:u}){let l=Q(null),f=e.text,d=t.agreed,g=t.terms!==null&&t.terms.state==="withdrawn",w=t.terms?new Date(t.terms.at).toLocaleDateString([],{day:"numeric",month:"short",year:"numeric"}):"";return J(()=>{l.current&&l.current.focus()},[d]),a("div",{class:"terms-back",onClick:c=>{c.target===c.currentTarget&&u()},children:a("div",{ref:l,class:"terms",role:"dialog","aria-modal":"true","aria-labelledby":"silc-terms-title",tabIndex:-1,onKeyDown:c=>{c.key==="Escape"?(c.preventDefault(),c.stopPropagation(),u()):c.key==="Tab"&&l.current&&(c.stopPropagation(),Mt(c,l.current))},children:[a("h2",{id:"silc-terms-title",class:"terms__title",children:f.title}),a("div",{class:"terms__text",dangerouslySetInnerHTML:{__html:e.html}}),e.privacyUrl?a("p",{class:"terms__privacy",children:a("a",{href:e.privacyUrl,target:"_blank",rel:"noopener",children:f.privacy})}):null,a("p",{class:`terms__state${d?" is-agreed":""}`,role:"status",children:d?Un(f.agreedOn,w):g?Un(f.withdrewOn,w):t.declined?f.declined:""}),i?a("p",{class:"field__error",role:"alert",children:i}):null,a("div",{class:"terms__btns",children:[d?a("button",{type:"button",class:"btn-s",disabled:n,onClick:o,children:f.withdraw}):a("button",{type:"button",class:"btn-p",disabled:n,onClick:r,children:f.agree}),a("button",{type:"button",class:"btn-s",onClick:u,children:f.close})]})]})})}function Mt(e,t){let n=Array.from(t.querySelectorAll('button, [href], input, textarea, select, [tabindex]:not([tabindex="-1"])')).filter(f=>!f.disabled&&f.getClientRects().length>0);if(!n.length){e.preventDefault();return}let r=t.getRootNode().activeElement,o=n[0],u=n[n.length-1],l=r instanceof HTMLElement&&r!==t&&t.contains(r);e.shiftKey&&(r===o||!l)?(e.preventDefault(),u.focus()):!e.shiftKey&&(r===u||!l)&&(e.preventDefault(),o.focus())}var Ki="silc_watch";function ee(e,t,n){let i=e.settings[t];return i==null?n:i}function Le(e){let t=0;return(e||[]).forEach(n=>{!n.local&&n.seq>t&&(t=n.seq)}),t}function ge(e,t){let n=new Map;return(e||[]).forEach(i=>n.set(i.seq,i)),t.forEach(i=>n.set(i.seq,i)),[...n.values()].sort((i,r)=>i.seq-r.seq)}function Ze(e,t){return(t.lastMessageAt||"").localeCompare(e.lastMessageAt||"")}function Xn(e,t){return e.filter("page",{url:window.location.href,title:document.title},t)}function ei(e,t){return[...new Set([...e?[e]:[],...t.filter(n=>n.status!=="resolved").map(n=>n.id)])].slice(0,5)}function Yi(e){let t={home:e.map(n=>n.home),prechat:e.map(n=>n.prechat),messages:e.map(n=>n.messages),screens:{},tabs:[],composer:[],bubble:{}};return e.forEach(n=>{Object.assign(t.screens,n.screens),t.tabs.push(...n.tabs||[]),t.composer.push(...n.composer||[]),Object.assign(t.bubble,n.bubble)}),t}function Ji({cfg:e,loader:t,control:n}){let i=t.hooks,r=de(()=>En(e,t.transport),[e]),[o,u]=P(!0),[l,f]=P("loading"),[d,g]=P(null),[w,c]=P(null),[m,S]=P([]),[x,T]=P(null),[A,k]=P({}),[B,O]=P([]),[b,E]=P({}),[L,I]=P({}),[N,H]=P(null),[K,R]=P({name:"",email:"",topic:"",text:"",phone:"",country:""}),[V,ie]=P(!1),[Y,te]=P(document.visibilityState!=="hidden"),[Z,me]=P(()=>i.filter("opening",null)),[Ce,ve]=P(()=>t.privacy()),[ti]=P(()=>t.privacy().terms!==null),[ni,At]=P(!1),[ii,Pt]=P(!1),[ai,Qe]=P(null),Lt=Q(null),ae=Q(null),[Te,ri]=P("chat"),oi=Math.max(1,Number(ee(e,"realtime.poll_active_seconds",3)))*1e3,Dt=Math.max(2,Number(ee(e,"realtime.poll_idle_seconds",10)))*1e3,C=Q({cursor:-1,convs:m,currentId:x,messages:A,open:o,visible:Y,draft:K,lastActive:Date.now(),lastEvent:Date.now(),lastBeat:0,lastTyping:0,focusLauncher:!1,tabs:[],asking:{},kick:()=>{},handle:s=>Promise.resolve(),openConversation:s=>{}}),Xe=()=>{let s=C.current,h=Date.now(),v=h-Math.max(s.lastActive,s.lastEvent)>=12e4;s.lastActive=h,v&&s.kick()},De=de(()=>{let s=wn(i.filter("analytics",!!e.analytics,e));return{started:(h,v,y)=>xn(s,h,v,y),lead:h=>yn(s,h,vn(h))}},[]);C.current.convs=m,C.current.draft=K,C.current.currentId=x,C.current.messages=A,C.current.open=o,C.current.visible=Y;let W=m.find(s=>s.id===x)||null,Ht=Zi(),Rt=()=>{window.setTimeout(()=>{let s=ae.current&&!ae.current.querySelector(".terms")&&ae.current.querySelector(".pane:not([hidden]) [data-autofocus]");s&&s.focus()},30)},Ot=()=>{u(!1),C.current.focusLauncher=!0,t.launcher.focus()};Ae(()=>{n.toggle=()=>u(s=>!s),n.refresh=()=>{let s=i.filter("opening",null);if(s){me(s),T(null),O([]),f("chat");return}r.call("visitor/session",{body:{}}).then(h=>{let v=C.current.convs.map(_=>_.id),y=[...h.conversations].sort(Ze);S(y),c(h.contact),i.run("session",h);let M=y.find(_=>_.status!=="resolved"&&v.indexOf(_.id)<0);M&&!C.current.open&&C.current.openConversation(M.id),C.current.kick()}).catch(()=>{})}},[n]),J(()=>{t.setOpen(o),!o&&C.current.focusLauncher&&(C.current.focusLauncher=!1,t.launcher.focus()),o&&(C.current.lastActive=Date.now(),C.current.kick(),Rt())},[o,l]),J(()=>{let s=()=>{let h=document.visibilityState!=="hidden";te(h),h&&!C.current.visible&&(C.current.visible=!0,C.current.lastEvent=Date.now(),C.current.kick())};return document.addEventListener("visibilitychange",s),()=>document.removeEventListener("visibilitychange",s)},[]),J(()=>{let s=i.filter("firstLoad",{});s.stop||Promise.resolve(s.before||null).then(h=>Promise.all([r.call("widget/status").catch(()=>null),r.call("visitor/session",{body:{}}).catch(()=>null)]).then(([v,y])=>{if(i.filter("stopLoad",!1,y))return;g(v);let M=y?[...y.conversations].sort(Ze):[];S(M),c(y?y.contact:null),i.run("session",y);let _=M.find(z=>z.status!=="resolved")||M.find(z=>z.canRate&&!z.rating);h&&h.conversation?He(h.conversation):h&&h.home?f("home"):i.filter("opening",null)?et(y?y.contact:null,v):_?He(_.id):M.length?f("home"):et(y?y.contact:null,v)}))},[]);let ce=s=>{S(h=>{let v=h.find(M=>M.id===s.id);return[s.preview||!v?s:{...s,preview:v.preview},...h.filter(M=>M.id!==s.id)].sort(Ze)})},si=m.map(s=>{let h=(A[s.id]||[]).filter(M=>M.author!=="system"&&!M.local&&(M.text||M.attachments.length)),v=h[h.length-1],y=v?v.text||v.attachments.map(M=>M.name).join(", "):"";return y?{...s,preview:y.replace(/\s+/g," ").trim()}:s}),li=(s,h)=>{if(!i.filter("askPrechat",!0)||!ee(e,"prechat.enabled",!0)||yt())return!1;let v=ee(e,"prechat.name","optional")!=="off"&&!(s&&s.name),y=ee(e,"prechat.email","required_offline")!=="off"&&!(s&&s.email),M=ee(e,"prechat.phone","off")!=="off"&&!(s&&s.phone);return v||y||M||!!ee(e,"prechat.topic",!1)||!h},et=(s=w,h=d)=>{T(null),O([]),H(null);let v=i.filter("opening",null);f(li(s,h)&&!(v&&v.direct)?"prechat":"chat")},He=s=>{T(s),O([]),H(null),f("chat"),r.call(`visitor/conversations/${s}/messages`).then(h=>{(C.current.messages[s]||[]).some(v=>v.author==="contact")||De.started(s,"operator"),ce(h.conversation),k(v=>({...v,[s]:ge(v[s],h.messages)}))}).catch(h=>H(h.message))};C.current.openConversation=He;let tt=async s=>{let h=Le(C.current.messages[s]),v=await r.call(`visitor/conversations/${s}/messages?after_seq=${h}`);if(ce(v.conversation),v.messages.length&&(k(y=>({...y,[s]:ge(y[s],v.messages)})),v.messages.some(y=>y.author!=="contact")&&E(y=>({...y,[s]:0}))),v.conversation.aiHelping){let y=ge(C.current.messages[s],v.messages),M=y.filter(_=>_.author!=="system");M.length&&M[M.length-1].author==="contact"&&it(s,Le(y))}},xe=W?`${W.id}:${W.handler}:${W.agent?W.agent.name:""}`:"",It=Q(xe);J(()=>{let s=It.current;It.current=xe,!(!xe||!s||s.split(":")[0]!==xe.split(":")[0]||s===xe)&&r.call("widget/status").then(g).catch(()=>{})},[xe]),J(()=>{if(!o||!Y||l!=="chat"||!W)return;let s=Le(A[W.id]);s>W.readUpto&&W.unread>0&&r.call(`visitor/conversations/${W.id}/read`,{body:{seq:s}}).then(h=>ce(h.conversation)).catch(()=>{})},[o,Y,l,W&&W.id,W&&W.unread,A]),J(()=>{let s=o&&Y&&l==="chat"?x:null;t.setBadge(m.reduce((v,y)=>v+(y.id===s?0:y.unread),0));let h=m.filter(v=>v.status!=="resolved").slice(0,5).map(v=>v.id);Pn(Ki,h.length?JSON.stringify(h):null)},[m,o,Y,l,x]),J(()=>{let s=!1,h=0,v=async _=>{let z=new Set;_.forEach(D=>{let oe=D.conversation;if(!(!oe||!i.filter("event",!0,D))){if(D.type==="message.created"||D.type==="status.changed")z.add(oe);else if(D.type==="typing"&&D.payload.who!=="contact")E(be=>({...be,[oe]:Date.now()+6e3}));else if(D.type==="seen"){let be=Number(D.payload.seq)||0;S(ye=>ye.map(we=>we.id===oe&&be>we.seenUpto?{...we,seenUpto:be}:we))}}});for(let D of z)await tt(D).catch(()=>{})},y=!1,M=async()=>{if(y)return;y=!0;let _=C.current,z=ei(_.currentId,_.convs),D=Dt;if(z.length&&_.visible){let oe=_.open&&Date.now()-_.lastBeat>3e4;try{let ye=await r.call(`events?scope=visitor${_.cursor>=0?"&cursor="+_.cursor:""}${z.map(lt=>"&watch[]="+lt).join("")}${oe?"&beat=1":""}`);oe&&(_.lastBeat=Date.now());let we=_.cursor<0;_.cursor=Number(ye.cursor)||0,(ye.events||[]).length&&(_.lastEvent=Date.now()),we?await Promise.all(z.map(lt=>tt(lt).catch(()=>{}))):await v(ye.events||[])}catch{}let be=Date.now();D=i.filter("pollDelay",_.open&&be-_.lastActive<6e4?oi:Hn(Dt,be-Math.max(_.lastActive,_.lastEvent)))}y=!1,s||(window.clearTimeout(h),h=window.setTimeout(M,D))};return C.current.kick=()=>{window.clearTimeout(h),h=window.setTimeout(M,50)},C.current.handle=v,M(),()=>{s=!0,window.clearTimeout(h)}},[]),J(()=>{let s=x&&b[x]||0;if(s>Date.now()){let h=window.setTimeout(()=>E(v=>({...v})),s-Date.now()+20);return()=>window.clearTimeout(h)}},[b,x]);let nt=async(s,h,v)=>{i.run("sending");let y=v||"l"+Date.now()+Math.random().toString(36).slice(2,6),M={seq:Number.MAX_SAFE_INTEGER,author:"contact",name:null,initials:null,text:s,channel:"chat",at:new Date().toISOString(),attachments:h,local:"sending",key:y};O(_=>[..._.filter(z=>z.key!==y),M]),H(null),Xe();try{if(C.current.currentId){let _=C.current.currentId,z=await r.call(`visitor/conversations/${_}/messages`,{body:{text:s,attachments:h.map(D=>D.id)}});ce(z.conversation),k(D=>({...D,[_]:ge(D[_],z.messages)})),(z.conversation.handler==="ai"||z.conversation.aiHelping)&&it(_,Le(ge(C.current.messages[_],z.messages)))}else{let _=C.current.draft,z={text:s,page:Xn(i,e)};_.name.trim()&&(z.name=_.name.trim()),_.email.trim()&&(z.email=_.email.trim()),_.topic.trim()&&(z.topic=_.topic.trim()),_.phone&&_.phone.trim()&&(z.phone=_.phone.trim(),z.phone_country=_.country),Z&&Object.assign(z,Z.body);let D=await r.call("visitor/conversations",{body:z});ve(t.privacy()),t.recheck(),c(D.contact),i.run("chatStarted",D),ce(D.conversation),k(oe=>({...oe,[D.conversation.id]:ge(oe[D.conversation.id],D.messages)})),T(D.conversation.id),C.current.currentId=D.conversation.id,De.started(D.conversation.id,Z?Z.source:"launcher",Z?Z.params:void 0),_.email.trim()&&(De.lead(D.conversation.id),i.run("emailGiven",_.email.trim(),D)),i.run("openingUsed"),me(null),C.current.kick(),(D.conversation.handler==="ai"||D.conversation.aiHelping)&&it(D.conversation.id,Le(D.messages))}return O(_=>_.filter(z=>z.key!==y)),!0}catch(_){return O(z=>z.map(D=>D.key===y?{...D,local:"failed"}:D)),H(_ instanceof X?_.message:p("Something went wrong. Please try again.","sales-igniter-live-chat-ai-chatbot-lite")),!1}},it=(s,h)=>{if(C.current.asking[s])return;C.current.asking[s]=!0;let v=y=>I(M=>({...M,[s]:y(M[s]||{text:"",status:null,after:h})}));v(()=>({text:"",status:null,after:h})),r.stream(`visitor/conversations/${s}/ai`,{after_seq:h,page:Xn(i,e)},(y,M)=>{y==="delta"&&typeof M.text=="string"?v(_=>({..._,text:_.text+M.text,status:null})):y==="status"&&typeof M.text=="string"?v(_=>({..._,status:M.text})):y==="done"&&M.conversation?(ce(M.conversation),k(_=>({..._,[s]:ge(_[s],M.messages||[])})),v(()=>null)):y==="error"&&typeof M.message=="string"&&M.message!=="taken_over"&&H(M.message)}).then(y=>y?void 0:tt(s)).catch(()=>{}).then(()=>{C.current.asking[s]=!1,v(()=>null),C.current.kick()})},ci=s=>{nt(s.text,s.attachments,s.key)},ui=async s=>{let h=C.current.currentId;if(!h)throw new X(400,"silc_upload",p("Send a message first, then add files.","sales-igniter-live-chat-ai-chatbot-lite"),null);let v=new FormData;return v.append("file",s,s.name),(await r.call(`visitor/conversations/${h}/attachments`,{form:v})).attachment},di=s=>{Xe();let h=C.current.currentId;if(!h)return;let v=y=>{C.current.lastTyping=Date.now(),r.call(`visitor/conversations/${h}/typing`,{body:y}).catch(()=>{})};i.filter("typing",!1,{text:s,last:C.current.lastTyping,post:v})||Date.now()-C.current.lastTyping>=3e3&&v({})},pi=()=>{x&&r.call(`visitor/conversations/${x}/handoff`,{body:{}}).then(s=>{ce(s.conversation),k(h=>({...h,[s.conversation.id]:ge(h[s.conversation.id],s.messages)}))}).catch(s=>H(s.message))},fi=async s=>{if(!x)return p("Send a message first.","sales-igniter-live-chat-ai-chatbot-lite");try{let h=await r.call(`visitor/conversations/${x}/email`,{body:{email:s}});return c(h.contact),De.lead(x),i.run("emailGiven",s,h),null}catch(h){return h instanceof X?h.message:p("Please check the email address.","sales-igniter-live-chat-ai-chatbot-lite")}},hi=async(s,h,v,y)=>{let M=C.current.currentId;if(!M)return p("Send a message first.","sales-igniter-live-chat-ai-chatbot-lite");try{let _=await r.call(`visitor/conversations/${M}/phone`,{body:{phone:s,phone_country:h,callback:v,when:y}});return c(_.contact),ce(_.conversation),i.run("phoneGiven",_),null}catch(_){return _ instanceof X?_.message:p("Please check the phone number.","sales-igniter-live-chat-ai-chatbot-lite")}},gi=async(s,h)=>{let v=C.current.currentId;if(!v)return null;try{let y=await r.call(`visitor/conversations/${v}/rating`,{body:{rating:s,comment:h}});return ce(y.conversation),null}catch(y){return y instanceof X?y.message:p("Something went wrong. Please try again.","sales-igniter-live-chat-ai-chatbot-lite")}},pe=d&&d.terms?d.terms:null,zt=s=>{Lt.current=s,Qe(null),ve(t.privacy()),At(!0)},mi=()=>{At(!1);let s=Lt.current;window.setTimeout(()=>{if(s&&s.isConnected)s.focus();else{let h=ae.current&&ae.current.querySelector("[data-autofocus]");h&&h.focus()}},0)},Bt=async s=>{Pt(!0),Qe(null);try{await r.call("visitor/terms",{body:{agree:s}})}catch(h){Qe(h instanceof X?h.message:p("Something went wrong. Please try again.","sales-igniter-live-chat-ai-chatbot-lite"))}Pt(!1),ve(t.privacy()),t.recheck()},Nt=pe&&pe.line&&!ti?a(Zn,{terms:pe,onOpen:zt}):null,bi=pe&&(pe.line||Ce.terms)?a("button",{type:"button",class:"btn-link btn-link--small","aria-haspopup":"dialog",onClick:s=>zt(s.currentTarget),children:pe.text.title}):null,at=s=>{ri(s);let h=C.current.tabs.find(v=>v.id===s);h&&h.onPick&&h.onPick()},_i=de(()=>i.filter("chatParts",[]),[]),re=Yi(_i.map(s=>s({cfg:e,loader:t,client:r,view:l,contact:w,conversations:m,currentId:x,followed:ei(x,m),show:f,open:h=>C.current.openConversation(h),proved:h=>{c(h.contact),S([...h.conversations].sort(Ze))},pick:at,focus:Rt,events:h=>{C.current.handle(h).catch(()=>{})},kick:()=>C.current.kick()})));C.current.tabs=re.tabs;let rt=l in re.screens,ot=re.tabs.filter(s=>s.shown),Ee=ot.length>0&&l!=="loading"&&!rt,Re=!Ee||Te==="chat",fe=["chat",...ot.map(s=>s.id)],st=e.siteName||document.title,Ut=Qi(d,e,l==="chat"?W:null);return a("div",{ref:ae,class:`panel${o?"":" is-hidden"}`,role:"dialog","aria-modal":Ht?"true":"false","aria-labelledby":"silc-title",hidden:!o,onKeyDown:s=>{s.key==="Escape"?(s.stopPropagation(),Ot()):s.key==="Tab"&&Ht&&ae.current&&Mt(s,ae.current)},onPointerDown:Xe,children:[a("header",{class:"head",children:[l==="chat"&&Re&&m.length>0?a("button",{type:"button",class:"ibtn on-head","aria-label":p("All conversations","sales-igniter-live-chat-ai-chatbot-lite"),onClick:()=>f("home"),children:a(j,{name:"back",size:20})}):null,a(Xi,{team:d?d.team:[],siteName:st,agent:W&&W.agent,show:ee(e,"widget.show_team",!0)!==!1}),a("div",{class:"head__text",children:[a("strong",{id:"silc-title",class:"head__name",children:W&&W.agent?W.agent.name:st}),rt?null:a("span",{class:"head__status",children:[a("i",{class:`dot ${Ut.tone}`,"aria-hidden":"true"}),Ut.text]})]}),l==="chat"&&Re&&x&&ee(e,"prechat.phone","off")!=="off"?a("button",{type:"button",class:`ibtn on-head${V?" is-on":""}`,"aria-label":w&&w.phone?p("Change your phone number","sales-igniter-live-chat-ai-chatbot-lite"):p("Add your phone number","sales-igniter-live-chat-ai-chatbot-lite"),"aria-pressed":V?"true":"false",onClick:()=>ie(s=>!s),children:a(j,{name:"phone",size:18})}):null,a("button",{type:"button",class:"ibtn on-head","aria-label":p("Close the chat","sales-igniter-live-chat-ai-chatbot-lite"),onClick:Ot,children:a(j,{name:"close",size:20})})]}),Ee?a("div",{class:"tabs",role:"tablist","aria-label":p("Support","sales-igniter-live-chat-ai-chatbot-lite"),onKeyDown:s=>{if(/^(Arrow(Left|Right)|Home|End)$/.test(s.key)){s.preventDefault();let h=fe.indexOf(Te),v=s.key==="ArrowLeft"?fe.length-1:1,y=s.key==="Home"?fe[0]:s.key==="End"?fe[fe.length-1]:fe[(h+v)%fe.length];at(y);let M=ae.current&&ae.current.querySelector("#silc-tab-"+y);M&&M.focus()}},children:fe.map(s=>a("button",{type:"button",role:"tab",id:"silc-tab-"+s,class:"tab","aria-selected":Te===s,"aria-controls":"silc-pane-"+s,tabIndex:Te===s?0:-1,onClick:()=>at(s),children:s==="chat"?se("Chat","a tab of the chat panel","sales-igniter-live-chat-ai-chatbot-lite"):ot.find(h=>h.id===s).label},s))}):null,a("div",{class:"pane",id:"silc-pane-chat",role:Ee?"tabpanel":void 0,"aria-labelledby":Ee?"silc-tab-chat":void 0,hidden:!Re,children:[l==="loading"?a("div",{class:"loading","aria-live":"polite",children:[a("span",{class:"dots","aria-hidden":"true",children:[a("i",{}),a("i",{}),a("i",{})]}),a("span",{class:"sr",children:p("Loading the chat","sales-igniter-live-chat-ai-chatbot-lite")})]}):null,rt?re.screens[l]:null,l==="home"?a(Gn,{title:String(ee(e,"widget.title",p("Hi, how can we help?","sales-igniter-live-chat-ai-chatbot-lite"))),convs:si,siteName:st,onOpen:He,onNew:()=>et(),extra:re.home,footer:bi}):null,l==="prechat"?a(Kn,{cfg:e,status:d,values:K,extra:re.prechat,terms:Nt,onSkip:s=>{R(s),C.current.draft=s,f("chat")},onStart:s=>{R(s),C.current.draft=s,f("chat"),nt(s.text.trim(),[])}}):null,l==="chat"?a(G,{children:[a(Yn,{cfg:e,status:d,contact:w,conversation:W,messages:[...x?A[x]||[]:Z?[Z.greeting]:[],...B],typing:!!(x&&(b[x]||0)>Date.now()&&!L[x]),stream:x&&L[x]||null,error:N,onDismissError:()=>H(null),onRetry:ci,onHandoff:pi,onEmail:fi,onPhone:hi,phoneOpen:V,onPhoneClose:()=>ie(!1),onRate:gi,askEmail:i.filter("askEmail",!0),extra:re.messages,bubble:re.bubble}),a(Jn,{canAttach:!!x,closed:!!(W&&W.status==="resolved"),onSend:(s,h)=>nt(s,h),onTyping:di,upload:ui,terms:x?null:Nt,parts:re.composer})]}):null]}),re.tabs.map(s=>Ee&&s.shown||s.keep?a("div",{class:"pane",id:"silc-pane-"+s.id,role:"tabpanel","aria-labelledby":"silc-tab-"+s.id,hidden:Re||Te!==s.id,children:s.pane},s.id):null),ni&&pe?a(Qn,{terms:pe,privacy:Ce,busy:ii,error:ai,onAgree:()=>void Bt(!0),onWithdraw:()=>void Bt(!1),onClose:mi}):null]})}function Zi(){let e=de(()=>window.matchMedia("(max-width: 480px)"),[]),[t,n]=P(e.matches);return J(()=>{let i=()=>n(e.matches);return e.addEventListener("change",i),()=>e.removeEventListener("change",i)},[e]),t}function Qi(e,t,n){if(n&&n.status!=="resolved"&&n.handler==="human"&&n.agent)return{tone:"green",text:String(ee(t,"widget.reply_time",p("Usually replies in a few minutes","sales-igniter-live-chat-ai-chatbot-lite")))};if(n&&n.status!=="resolved"&&n.handler==="ai")return{tone:"blue",text:p("Our AI assistant can help right now","sales-igniter-live-chat-ai-chatbot-lite")};if(!e)return{tone:"grey",text:""};if(e.online)return{tone:"green",text:String(ee(t,"widget.reply_time",p("Usually replies in a few minutes","sales-igniter-live-chat-ai-chatbot-lite")))};if(e.ai)return{tone:"blue",text:p("Our AI assistant can help right now","sales-igniter-live-chat-ai-chatbot-lite")};if(e.nextOpen){let i=new Date(e.nextOpen),r=i.toDateString()===new Date().toDateString(),o=i.toLocaleTimeString([],{hour:"2-digit",minute:"2-digit"}),u=i.toLocaleDateString([],{weekday:"short"});return{tone:"amber",text:r?ne(p("We're away \xB7 back at %s","sales-igniter-live-chat-ai-chatbot-lite"),o):ne(p("We're away \xB7 back %1$s %2$s","sales-igniter-live-chat-ai-chatbot-lite"),u,o)}}return{tone:"amber",text:p("We're away right now","sales-igniter-live-chat-ai-chatbot-lite")}}function Xi({team:e,siteName:t,agent:n,show:i}){let r=n?[n]:i?e.slice(0,3):[];return r.length?a("span",{class:"team","aria-hidden":"true",children:r.map((o,u)=>a("span",{class:`av av--head tone${u%3}`,children:o.initials},o.name+u))}):a("span",{class:"team","aria-hidden":"true",children:a("span",{class:"av av--head",children:(t||"?").trim().slice(0,1).toUpperCase()})})}var Se=null,ea=(e,t)=>({setBadge:()=>{},setOpen:()=>{},stopPolling:()=>{},privacy:()=>({banner:null,declined:!1,agreed:!1,terms:null}),recheck:()=>{},hooks:Ln(),transport:Dn(t),...e});window.silcChat=Object.assign(window.silcChat||{},{refresh(){Se&&Se.refresh()},mount(e,t,n,i){if(Se){Se.toggle();return}let r=ea(i,t.restUrl);r.stopPolling(),r.hooks.filter("storage",!0,t)||An(),Vn(t.linkHosts),Sn(t),Se={toggle:()=>{},refresh:()=>{}};let o=document.createElement("style");o.textContent=hn,e.appendChild(o),r.hooks.run("chat",{jsx:a,jsxs:a,useState:P,useEffect:J,useLayoutEffect:Ae,useMemo:de,useRef:Q,ApiError:X,Linkified:Je,aiLinkAllowed:Ye},e),$n(r.hooks.filter("labels",Ct()));let u=document.createElement("div");u.className="app",e.appendChild(u),nn(a(Ji,{cfg:t,loader:r,control:Se}),u)}});})();
