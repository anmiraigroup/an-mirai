(()=>{'use strict';
const add=document.getElementById('rtAddToggle'),panel=document.getElementById('rtFormPanel'),close=document.getElementById('rtFormClose'),cancel=document.getElementById('rtCancel');
const company=document.getElementById('rtCompany'),employee=document.getElementById('rtEmployee'),purposeOptions=[...document.querySelectorAll('input[name="purpose"]')],other=document.getElementById('rtOtherPurpose');
const filterCompany=document.getElementById('rtFilterCompany'),filterEmployee=document.getElementById('rtFilterEmployee');
const filterToggle=document.getElementById('rtFilterToggle'),advancedFilters=document.getElementById('rtAdvancedFilters');
filterToggle?.addEventListener('click',()=>{const expanded=filterToggle.getAttribute('aria-expanded')!=='true';filterToggle.setAttribute('aria-expanded',expanded?'true':'false');if(advancedFilters)advancedFilters.hidden=!expanded;const label=expanded?window.RETURN_TRIP_TEXT?.collapseFilters:window.RETURN_TRIP_TEXT?.advancedFilters;if(label){filterToggle.title=label;filterToggle.setAttribute('aria-label',label);}});
const monthPicker=document.getElementById('rtMonthPicker');monthPicker?.addEventListener('change',()=>{if(!/^\d{4}-\d{2}$/.test(monthPicker.value))return;const url=new URL(location.href);url.searchParams.set('view','calendar');url.searchParams.set('month',monthPicker.value);location.assign(url.toString());});
function showForm(show){if(!panel)return;panel.hidden=!show;add?.setAttribute('aria-expanded',show?'true':'false');if(show){panel.scrollIntoView({behavior:'smooth',block:'start'});setTimeout(()=>company?.focus({preventScroll:true}),120);}}
add?.addEventListener('click',()=>showForm(panel.hidden));
[close,cancel].forEach(button=>button?.addEventListener('click',()=>{if(new URLSearchParams(location.search).has('edit'))location.href=location.pathname;else showForm(false);}));
function filterWorkers(companySelect,workerSelect,includeEmpty=true){
 if(!companySelect||!workerSelect)return;
 const selectedCompany=companySelect.value;let selectedStillVisible=false;
 [...workerSelect.options].forEach((option,index)=>{if(index===0)return;const visible=!selectedCompany||option.dataset.company===selectedCompany;option.hidden=!visible;option.disabled=!visible;if(option.selected&&visible)selectedStillVisible=true;});
 if(!selectedStillVisible&&workerSelect.selectedOptions[0]?.hidden)workerSelect.value='0';
}
company?.addEventListener('change',()=>{if(employee)employee.value='';filterWorkers(company,employee);});
filterWorkers(company,employee);filterWorkers(filterCompany,filterEmployee);
filterCompany?.addEventListener('change',()=>{if(filterEmployee)filterEmployee.value='0';filterWorkers(filterCompany,filterEmployee);});
purposeOptions.forEach(option=>option.addEventListener('change',()=>{if(!other)return;const active=purposeOptions.some(item=>item.checked&&item.value==='other');other.hidden=!active;const input=other.querySelector('input');if(input){input.required=active;if(!active)input.value='';}}));
const ticket=document.querySelector('.rt-ticket-field .form-check-input'),ticketLabel=document.querySelector('.rt-switch-label');
ticket?.addEventListener('change',()=>{if(ticketLabel)ticketLabel.textContent=ticket.checked?ticketLabel.dataset.on:ticketLabel.dataset.off;});
})();
