'use strict';
(()=>{const root=document.documentElement;if(root.dataset.theme!=='system')return;const media=window.matchMedia('(prefers-color-scheme: dark)');const apply=()=>root.dataset.theme=media.matches?'dark':'light';apply();media.addEventListener?.('change',apply);})();
