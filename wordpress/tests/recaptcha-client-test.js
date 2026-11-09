// Fake provider: test modal lifecycle without network or sending leads.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');

(async () => {
  for (const path of ['assets/js/forms.js', 'wordpress/ats-site/assets/site/js/forms.js']) {
    const source = fs.readFileSync(path, 'utf8');
    const helper = source.slice(
      source.indexOf('const recaptchaEnabled'),
      source.indexOf('function clearFormErrors'),
    );
    let options;
    let renders = 0;
    let token = '';
    const element = () => ({ setAttribute() {}, append() {}, before() {}, addEventListener() {} });
    const context = vm.createContext({
      form: {
        dataset: { recaptchaEnabled: '1', recaptchaSiteKey: 'public' },
        querySelector: element,
      },
      backdrop: { hidden: false },
      document: { createElement: element },
      window: {
        grecaptcha: {
          render(box, config) {
            options = config;
            renders++;
            return 0;
          },
          reset() {
            token = '';
          },
          getResponse() {
            return token;
          },
        },
      },
      setTimeout,
      clearTimeout,
    });
    vm.runInContext(helper, context);
    const run = (code) => vm.runInContext(code, context);
    await run('startRecaptcha()');
    assert.equal(options.size, 'compact');
    assert.equal(run('recaptchaResponse()'), '');
    token = 'valid';
    options.callback();
    assert.equal(run('recaptchaResponse()'), 'valid');
    assert.match(run('recaptchaMessage.textContent'), /пройдена/);
    token = '';
    options['expired-callback']();
    assert.equal(run('recaptchaResponse()'), '');
    assert.match(run('recaptchaMessage.textContent'), /истёк/);
    token = 'old';
    await run('startRecaptcha()');
    assert.equal(renders, 1);
    assert.equal(run('recaptchaResponse()'), '');
    options['error-callback']();
    assert.match(run('recaptchaMessage.textContent'), /Не удалось/);
    token = 'old';
    run('resetRecaptcha()');
    assert.equal(run('recaptchaResponse()'), '');
    context.backdrop.hidden = true;
    await run('startRecaptcha()');
    assert.equal(renders, 1);
    context.backdrop.hidden = false;
    context.form.dataset.recaptchaSiteKey = '';
    await run('startRecaptcha()');
    assert.match(run('recaptchaMessage.textContent'), /недоступна/);
    console.log('OK:', path);
  }
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
