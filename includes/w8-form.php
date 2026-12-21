<?php
// Included by render_w8_shortcode; $type, $name, and $settings are local to that method.
$pdf_url = $type === 'w8ben' ? 'https://www.irs.gov/pub/irs-pdf/fw8ben.pdf' : 'https://www.irs.gov/pub/irs-pdf/fw8bene.pdf';
$fields = $this->w8_fields($type);
$required = ['beneficial_owner', 'country', 'permanent_address', 'permanent_city', 'permanent_country'];
$render_field = static function (string $key, string $label, bool $must = false, string $kind = 'text'): void {
  $id = 'w8_' . $key;
  echo '<div class="w9fc-field"><label for="' . esc_attr($id) . '">' . esc_html($label) . ($must ? ' <span class="w9fc-req">*</span>' : '') . '</label>';
  if ($kind === 'textarea') echo '<textarea id="' . esc_attr($id) . '" name="w8[' . esc_attr($key) . ']" rows="4" maxlength="3000"' . ($must ? ' required' : '') . '></textarea>';
  else echo '<input id="' . esc_attr($id) . '" name="w8[' . esc_attr($key) . ']" type="' . esc_attr($kind) . '" maxlength="255"' . ($must ? ' required' : '') . '>';
  echo '</div>';
};
$group = static function (array $keys, string $grid = 'w9fc-grid--2') use ($fields, $required, $render_field): void {
  echo '<div class="w9fc-grid ' . esc_attr($grid) . '">';
  foreach ($keys as $key) $render_field($key, $fields[$key], in_array($key, $required, true), $key === 'date_of_birth' ? 'date' : 'text');
  echo '</div>';
};
?>
<div class="w9fc-wrap w9fc-w8">
  <div class="w9fc-header"><h2>Form <?php echo esc_html($name); ?></h2>
    <p><?php echo $type === 'w8ben' ? 'For a foreign individual.' : 'For a foreign entity.'; ?> Complete and sign this secure form for the payer. Check the <a target="_blank" rel="noopener" href="<?php echo esc_url($pdf_url); ?>">IRS Form <?php echo esc_html($name); ?></a> and instructions for your circumstances. Do not send this record to the IRS.</p></div>
  <?php if (isset($_GET['w9_error'])): ?>
    <div class="w9fc-alert w9fc-alert--error" role="alert"><?php echo esc_html($this->friendly_error(sanitize_key(wp_unslash($_GET['w9_error'])))); ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['w9_success'])): ?>
    <div class="w9fc-alert w9fc-alert--success" role="status"><strong>Your <?php echo esc_html($name); ?> submission was received.</strong><div class="w9fc-note">The site administrator can review it in WordPress. If you supplied an email address, a receipt notice may also be sent there.</div></div>
  <?php endif; ?>
  <?php if ($this->submission_limit_reached()): ?>
    <?php echo $this->upgrade_notice_html('front'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
  <?php else: ?>
  <?php if (!$this->is_premium_active()): ?>
    <div class="w9fc-alert"><strong>Free plan:</strong> <?php echo esc_html((string)max(0, $this->free_submission_limit() - $this->current_submission_count())); ?> of <?php echo esc_html((string)$this->free_submission_limit()); ?> submissions remaining.</div>
  <?php endif; ?>
  <form class="w9fc-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="w9fc_req" value="<?php echo esc_attr($this->request_token_from_page()); ?>">
    <?php if ($type==='w8bene'): ?><p>Online signing supports corporations with Active NFFE status or Passive NFFE status without reportable U.S. owners. Use only your actual classification.</p><?php endif; ?>
    <div id="w8_inline_error" class="w9fc-alert w9fc-alert--error" role="alert" hidden></div>
    <div id="w8_pdf_unsupported" class="w9fc-alert w9fc-alert--error" role="alert" hidden><span id="w8_reason"></span> Check the correct form with your payer. If applicable, complete the <a href="<?php echo esc_url($pdf_url); ?>" target="_blank" rel="noopener">official IRS form</a> and provide it directly to your payer.</div>
    <input type="hidden" name="action" value="w9fc_w8_submit"><input type="hidden" name="w8_type" value="<?php echo esc_attr($type); ?>">
    <input type="hidden" name="w8_nonce" value="<?php echo esc_attr(wp_create_nonce('w9fc_submit_' . $type)); ?>">
    <input type="hidden" name="signature_data" id="w9fc_signature_data" value="">
    <div class="w9fc-card"><div class="w9fc-card__title">1. Beneficial owner</div>
      <?php $group(['beneficial_owner', 'country']); ?>
      <?php if ($type === 'w8bene'): ?>
        <?php $render_field('disregarded_entity', $fields['disregarded_entity']); ?>
        <div class="w9fc-grid w9fc-grid--2"><div class="w9fc-field"><label for="w8_chapter3_status">Chapter 3 status (entity type) <span class="w9fc-req">*</span></label>
        <select id="w8_chapter3_status" name="w8[chapter3_status]" required><option value="">Select entity type…</option>
        <?php foreach ($this->w8_chapter3_options() as $option) echo '<option value="' . esc_attr($option) . '">' . esc_html($option) . '</option>'; ?></select></div>
        <div class="w9fc-field"><label for="w8_chapter4_status">Chapter 4 / FATCA status <span class="w9fc-req">*</span></label>
        <select id="w8_chapter4_status" name="w8[chapter4_status]" required><option value="">Select FATCA status…</option>
        <?php foreach ($this->w8_chapter4_options() as $option) echo '<option value="' . esc_attr($option) . '">' . esc_html($option) . '</option>'; ?></select></div></div>
      <?php endif; ?>
      <div class="w9fc-grid w9fc-grid--2"><div class="w9fc-field"><label for="w8_email">Email for receipt (optional)</label><input id="w8_email" name="w8_email" type="email" autocomplete="email"></div></div>
    </div>
    <div class="w9fc-card"><div class="w9fc-card__title">2. Addresses</div>
      <?php $group(['permanent_address', 'permanent_city', 'permanent_country']); ?>
      <?php $group(['mailing_address', 'mailing_city', 'mailing_country']); ?>
      <p class="w9fc-hint">Use a permanent street address, not a P.O. box or in-care-of address (except where the IRS form permits a registered address).</p>
    </div>
    <div class="w9fc-card"><div class="w9fc-card__title">3. Tax identification and reference</div>
      <?php if ($type==='w8ben'): ?><p>Outside the line 6a account situation, you may leave the foreign TIN and line 6b box blank if not applicable. Treaty claims here require a U.S. or foreign TIN.</p><?php endif; ?>
      <?php $group(['us_tin', 'foreign_tin']); ?>
      <div class="w9fc-field"><label class="w9fc-check"><input type="checkbox" name="w8[ftin_not_required]" value="1"> Foreign TIN is not legally required (only if applicable)</label></div>
      <?php if ($type === 'w8ben'): $group(['reference', 'date_of_birth']); else: $group(['giin', 'reference']); endif; ?>
      <?php if ($type === 'w8ben'): ?><div class="w9fc-field"><label class="w9fc-check"><input type="checkbox" name="w8[financial_account]" value="1"> I am documenting a financial account at a U.S. office of a financial institution with related U.S.-source income reportable on Form 1042-S (line 6a). This workflow requires a birth date and foreign TIN or applicable line 6b exception for this case.</label></div><?php endif; ?>
    </div>
    <?php if ($type === 'w8bene'): ?>
      <div class="w9fc-card"><div class="w9fc-card__title">4. Entity and FATCA details</div>
        <p class="w9fc-hint">Automated official PDFs currently support a corporation with Active NFFE status or Passive NFFE status with no substantial U.S. owners. Other statuses require the manual official IRS PDF workflow.</p>
        <?php $group(['branch_status', 'branch_address', 'branch_giin']); ?>
        <?php $render_field('status_details', $fields['status_details'] . ' (part number and supporting facts)', false, 'textarea'); ?>
        <div class="w9fc-field"><label class="w9fc-check"><input type="checkbox" name="w8_status_cert" value="1"> I affirm that the applicable status certification and supporting facts stated above are correct.</label></div>
        <?php $render_field('us_owners', $fields['us_owners'], false, 'textarea'); ?>
        <div class="w9fc-field"><label class="w9fc-check"><input type="checkbox" name="w8[no_us_owners]" value="1"> If Passive NFFE, I certify that there are no substantial U.S. owners or controlling U.S. persons.</label></div>
        <div class="w9fc-cert"><label class="w9fc-check"><input type="checkbox" name="w8_active_cert" value="1"> If Active NFFE, I certify that this foreign entity is not a financial institution, less than 50% of its gross income for the preceding calendar year is passive income, and less than 50% of its assets produce or are held to produce passive income, calculated as a weighted quarterly average.</label><br>
        <label class="w9fc-check"><input type="checkbox" name="w8_passive_cert" value="1"> If Passive NFFE, I certify that this foreign entity is not a financial institution (other than an investment entity organized in a U.S. possession), nor certifying as a publicly traded NFFE or affiliate, excepted territory NFFE, active NFFE, direct reporting NFFE or sponsored direct reporting NFFE; it has no substantial U.S. owners or applicable controlling U.S. persons.</label></div>
      </div>
    <?php endif; ?>
    <div class="w9fc-card"><div class="w9fc-card__title"><?php echo $type === 'w8ben' ? '4' : '5'; ?>. Tax treaty benefits (if claiming)</div>
      <?php if ($type==='w8ben'): ?>
      <label><input type="checkbox" name="resident" value="1"> For line 9, I certify residence in the treaty country below within the meaning of its income tax treaty with the United States. Supply a U.S. or foreign TIN for this workflow.</label>
      <?php else: ?><p>Entity treaty claims, branches and statuses other than corporate Active or Passive NFFEs without U.S. owners require manual completion outside this workflow.</p><?php endif; ?>
      <?php $group(['treaty_country']); ?>
      <?php if ($type === 'w8bene'): ?><?php $render_field('lob', $fields['lob']); ?><?php endif; ?>
      <p class="w9fc-hint">Special rates require the article, rate, income type, and conditions. Leave this section blank if you are not claiming treaty benefits.</p>
      <?php $group(['treaty_article', 'treaty_rate', 'treaty_income', 'treaty_conditions']); ?>
    </div>
    <div class="w9fc-card"><div class="w9fc-card__title"><?php echo $type === 'w8ben' ? '5' : '6'; ?>. Certification and signature</div>
      <div class="w9fc-cert"><label class="w9fc-check"><input type="checkbox" name="w8_pdf_scope" value="1" required> I confirm this is the correct form<?php if ($type==="w8bene") echo ", I am not claiming treaty benefits,"; ?> and the income does not require Form W-8ECI, W-8IMY, Form 8233, or W-4. <?php if ($type === 'w8bene') echo 'The entity is a corporation with no disregarded entity or branch receiving payment.'; ?> <span class="w9fc-req">*</span></label></div>
      <div class="w9fc-cert"><p>You must make the following declaration by signing this form.</p><p><?php echo esc_html($this->w8_certification_text($type)); ?></p>
      <p class="w9fc-hint">Read the complete Part <?php echo $type === 'w8ben' ? 'III' : 'XXX'; ?> certification on the <a target="_blank" rel="noopener" href="<?php echo esc_url($pdf_url); ?>">official IRS form</a> before signing.</p>
      <label class="w9fc-check"><input type="checkbox" name="w8_certify" value="1" required> I make the applicable Form <?php echo esc_html($name); ?> certifications. <span class="w9fc-req">*</span></label><br>
      <label class="w9fc-check"><input type="checkbox" name="w8_capacity" value="1" required> I certify that I have capacity to sign for the person or entity identified above. <span class="w9fc-req">*</span></label></div>
      <div class="w9fc-field"><label for="w9fc_signature_canvas">Signature <span class="w9fc-req">*</span></label><div class="w9fc-sign">
        <canvas id="w9fc_signature_canvas" width="900" height="240" aria-label="Draw your signature" role="img"></canvas>
        <div class="w9fc-sign__tools"><button type="button" class="w9fc-btn" id="w9fc_clear_sig">Clear Signature</button><div class="w9fc-sign__hint">Draw your signature above (mouse or touch).</div></div></div>
        <p class="w9fc-sign-error" role="alert" hidden>Please draw your signature before submitting.</p></div>
      <div class="w9fc-grid w9fc-grid--2"><div class="w9fc-field"><label for="w8_signer">Printed name of signer <span class="w9fc-req">*</span></label><input id="w8_signer" name="w8_signer" type="text" maxlength="255" required></div>
      <div class="w9fc-field"><label for="w8_signed_date">Date signed (UTC) <span class="w9fc-req">*</span></label><input id="w8_signed_date" readonly name="w8_signed_date" type="date" required value="<?php echo esc_attr(gmdate('Y-m-d')); ?>"></div></div>
      <?php if (trim((string)$settings['recaptcha_site_key']) !== ''): ?><div class="w9fc-field"><label>Verification <span class="w9fc-req">*</span></label><div class="g-recaptcha" data-sitekey="<?php echo esc_attr($settings['recaptcha_site_key']); ?>"></div></div><script src="https://www.google.com/recaptcha/api.js" async defer></script><?php endif; ?>
    </div>
    <?php $this->signing_control($type); ?>
    <div class="w9fc-footer"><button class="w9fc-btn w9fc-btn--primary" type="submit">Sign and submit <?php echo esc_html($name); ?></button></div>
  </form>
  <script>document.addEventListener('DOMContentLoaded',function(){var form=document.querySelector('.w9fc-w8 .w9fc-form');if(!form)return;
  var status=form.querySelector('#w8_chapter4_status'),details=form.querySelector('#w8_status_details'),affirm=form.querySelector('[name="w8_status_cert"]');
  var noExtra=['Nonparticipating FFI','Participating FFI','Reporting Model 1 FFI','Reporting Model 2 FFI','Registered deemed-compliant FFI','Direct reporting NFFE','Account that is not a financial account','Active NFFE','Passive NFFE'];
  if(status){var update=function(){var required=status.value!==''&&noExtra.indexOf(status.value)===-1;details.required=required;affirm.required=required;};status.addEventListener('change',update);update();}
  var unsupported=form.querySelector('#w8_pdf_unsupported'), submit=form.querySelector('button[type="submit"]');
  var reason=form.querySelector('#w8_reason'), error=form.querySelector('#w8_inline_error');
  var field=function(name){return form.elements.namedItem('w8['+name+']');};
  var scope=function(){
    var chapter3=field('chapter3_status'), chapter4=field('chapter4_status'), messages=[];
    if(chapter3 && chapter3.value && chapter3.value!=='Corporation') messages.push('Chapter 3: '+chapter3.value+' is not supported online.');
    if(chapter4 && chapter4.value && !['Active NFFE','Passive NFFE'].includes(chapter4.value)) messages.push('Chapter 4: '+chapter4.value+' is not supported online.');
    if(chapter3) ['disregarded_entity','branch_status','branch_address','branch_giin','giin','lob','status_details','us_owners','treaty_country','treaty_article','treaty_rate','treaty_income','treaty_conditions'].forEach(function(key){
      var el=field(key);if(el && el.value.trim())messages.push(form.querySelector('label[for="'+el.id+'"]').textContent+' requires manual completion.');
    });
    reason.textContent=messages.join(' ');unsupported.hidden=!messages.length;submit.disabled=messages.length>0;
    var ftin=field('foreign_tin'),box=field('ftin_not_required'),acct=field('financial_account');
    ftin.setCustomValidity(ftin.value.trim() && box.checked?'Enter a foreign TIN or claim the exception, not both.':'');
    box.setCustomValidity(acct && !acct.checked && box.checked?'Line 6b only applies to qualifying account holders. Review the account question.':'');
    ftin.required=(!acct||acct.checked)&&!box.checked;
    var active=form.elements.w8_active_cert,passive=form.elements.w8_passive_cert,owners=field('no_us_owners');
    if(active){
    active.disabled=chapter4.value!=='Active NFFE';
    passive.disabled=owners.disabled=chapter4.value!=='Passive NFFE';
    [active,passive,owners].forEach(function(box){if(box.disabled)box.checked=false;});
  }
  var resident=form.querySelector('[name="resident"]');
  if(resident)resident.required=!!form.querySelector('#w8_treaty_country').value.trim();
  if(active)active.required=chapter4.value==='Active NFFE';if(passive)passive.required=chapter4.value==='Passive NFFE';if(owners)owners.required=chapter4.value==='Passive NFFE';var dob=form.querySelector('#w8_date_of_birth'),account=form.querySelector('[name="w8[financial_account]"]');if(dob&&account)dob.required=account.checked;};
  form.querySelectorAll('input,select,textarea').forEach(function(el){el.addEventListener('change',scope);el.addEventListener('input',scope);});scope();
  var pending=false;
  function show(message){error.textContent=message;error.hidden=false;error.scrollIntoView({block:'center'});}
  form.addEventListener('submit',function(event){
    if(pending){event.preventDefault();return;}
    scope();
    if(submit.disabled||!form.reportValidity()){event.preventDefault();return;}
    if(!form.elements.signature_data.value){event.preventDefault();show('Draw your signature before submitting.');return;}
    if(!window.fetch||new URL(form.action).origin!==location.origin)return;
    event.preventDefault();
    var body=new FormData(form),label=submit.textContent;
    body.set('w8_inline','1');pending=true;submit.disabled=true;submit.textContent='Submitting…';error.hidden=true;
    fetch(form.action,{method:'POST',body:body,credentials:'same-origin',redirect:'error'})
      .then(function(response){return response.json();})
      .then(function(result){
        if(!result.success){show(result.data);return;}
        var url=new URL(location.href);url.searchParams.delete('w9_error');url.searchParams.set('w9_success',result.data);location.assign(url.href);
      }).catch(function(){show('Unable to confirm receipt. Check with your payer before submitting again.');})
      .finally(function(){pending=false;submit.textContent=label;scope();if(window.grecaptcha && form.querySelector('.g-recaptcha'))grecaptcha.reset();});
  });
  });</script>
  <?php endif; ?>
</div>
