'use strict';
(()=>{
 const panel=document.querySelector('.esco-account-display-settings');
 if(panel){
  panel.querySelectorAll('.admin-appearance-menu input[name="position"]').forEach(input=>input.addEventListener('change',()=>input.form.requestSubmit()));
  panel.querySelectorAll('.admin-appearance-display input[name="display_mode"]').forEach(input=>input.addEventListener('change',()=>input.form.requestSubmit()));
  panel.querySelector('.admin-appearance-style select')?.addEventListener('change',event=>event.currentTarget.form.requestSubmit());
 }
 const deviceLabel=document.getElementById('adminDeviceLabel');
 if(deviceLabel){
  const updateDevice=()=>{
   const mode=deviceLabel.dataset.mode||'system',ua=navigator.userAgent||'';
   const tablet=/iPad|Tablet|Android(?!.*Mobile)/i.test(ua)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);
   const mobile=mode==='mobile'||(mode==='system'&&window.matchMedia('(max-width: 760px)').matches);
   const isTablet=mode==='tablet'||(mode==='system'&&tablet&&!mobile);
   deviceLabel.textContent=mobile?deviceLabel.dataset.labelMobile:(isTablet?deviceLabel.dataset.labelTablet:deviceLabel.dataset.labelDesktop);
  };
  updateDevice();window.addEventListener('resize',updateDevice,{passive:true});
 }
})();
