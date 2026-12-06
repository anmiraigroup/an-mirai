(function(){'use strict';
 document.querySelectorAll('[data-ct-toggle]').forEach(function(button){
   button.addEventListener('click',function(){
     var id=button.getAttribute('data-ct-toggle');
     var row=document.getElementById(id);if(!row)return;
     var visible=!row.hidden;
     document.querySelectorAll('.ct-edit-row:not([hidden])').forEach(function(other){other.hidden=true;});
     document.querySelectorAll('[data-ct-toggle]').forEach(function(other){other.setAttribute('aria-expanded','false');});
     row.hidden=visible;button.setAttribute('aria-expanded',String(!visible));
   });
 });
 document.querySelectorAll('[data-ct-confirm]').forEach(function(form){
   form.addEventListener('submit',function(event){if(!window.confirm(form.getAttribute('data-ct-confirm')||''))event.preventDefault();});
 });
})();
