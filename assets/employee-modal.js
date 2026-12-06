/* AnMirai v0.9.2 — employee detail popup, scoped to the employee module. */
'use strict';
(() => {
  const dialog = document.getElementById('employeeDetailDialog');
  const data = document.getElementById('employeeDetailData');
  const form = document.getElementById('employeeDetailForm');
  if (!dialog || !data || !form) return;
  let entries;
  try { entries = JSON.parse(data.textContent || '{}'); } catch { return; }
  const byId = id => document.getElementById(id);
  let previousFocus = null;
  function close() {
    if (typeof dialog.close === 'function' && dialog.open) dialog.close();
    else dialog.removeAttribute('open');
    if (previousFocus && previousFocus.isConnected) previousFocus.focus();
  }
  function show(row) {
    form.reset();
    byId('employeeModalAction').value = 'detail';
    byId('employeeDialogTitle').textContent=byId('employeeDialogTitle').dataset.editTitle;
    byId('employeeModalId').value = String(row.id);
    byId('employeeDialogCode').textContent = row.employee_code || '#' + row.id;
    byId('employeeModalAccountStatus').textContent = row.account_status_label || '';
    byId('employeeModalName').value = row.full_name || '';
    byId('employeeModalCompany').value = String(row.company_id);
    const visa = byId('employeeModalVisa');
    if (![...visa.options].some(option => option.value === row.visa_type)) {
      const option = new Option(row.visa_type,row.visa_type); visa.add(option);
    }
    visa.value = row.visa_type;
    byId('employeeModalExpiry').value = row.visa_expiry || '';
    byId('employeeModalBirth').value = row.date_of_birth || '';
    byId('employeeModalPhone').value = row.phone || '';
    byId('employeeModalStatus').value = row.work_status || '';
    for (const [field,key] of Object.entries({employeeModalKatakana:'katakana',employeeModalGender:'gender',employeeModalGroup:'group_number',employeeModalArrival:'arrival_date',employeeModalExpected:'expected_expiry',employeeModalDispatch:'dispatch_company_id',employeeModalAddress:'address_text',employeeModalResigned:'resignation_date',employeeModalSbi:'sbi_number',employeeModalJlpt:'jlpt_level',employeeModalNote:'note'})) {
      const control=byId(field); if(control) control.value=row[key]||'';
    }
    document.dispatchEvent(new CustomEvent('employee-profile-open',{detail:{row}}));
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open','');
    byId('employeeModalName').focus();
  }
  const newButton = byId('newEmployee');
  if (newButton) newButton.addEventListener('click', () => {
    previousFocus = newButton;
    form.reset();
    byId('employeeModalAction').value = 'add';
    byId('employeeModalId').value = '0';
    byId('employeeDialogTitle').textContent = byId('employeeDialogTitle').dataset.newTitle;
    byId('employeeDialogCode').textContent = '';
    byId('employeeModalAccountStatus').textContent = '';
    byId('employeeModalStatus').value = 'Có';
    document.dispatchEvent(new CustomEvent('employee-profile-open',{detail:{row:{id:0,portrait_key:''}}}));
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open','');
    byId('employeeModalName').focus();
  });
  document.querySelectorAll('[data-employee-detail]').forEach(button => {
    button.addEventListener('click', () => {
      const row = entries[button.dataset.employeeDetail];
      if (!row) return;
      previousFocus = button;
      show(row);
    });
  });
  dialog.querySelectorAll('[data-close-employee]').forEach(button => button.addEventListener('click',close));
  dialog.addEventListener('click', event => {
    if (event.target === dialog) close();
  });
})();

