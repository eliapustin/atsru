// Lifecycle checks with a fake widget; no browser, network or submitted leads.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');

(async () => {
  for (const path of ['assets/js/forms.js', 'wordpress/ats-site/assets/site/js/forms.js']) {
    const source = fs.readFileSync(path, 'utf8');
    const helper = source.slice(
      source.indexOf('const turnstileEnabled'),
      source.indexOf('function clearFormErrors'),
    );
    let options;
    let removed = 0;
    let renders = 0;
    const element = () => ({ setAttribute() {}, append() {}, before() {}, addEventListener() {} });
    const context = vm.createContext({
      form: {
        dataset: { turnstileEnabled: '1', turnstileSiteKey: 'public' },
        querySelector: element,
      },
      backdrop: { hidden: false },
      document: { createElement: element },
      window: {
        turnstile: {
          render(box, config) {
            options = config;
            renders++;
            return 'widget';
          },
          remove() {
            removed++;
          },
        },
      },
      setTimeout,
      clearTimeout,
    });
    vm.runInContext(helper, context);
    const run = (code) => vm.runInContext(code, context);
    await run('startTurnstile()');
    assert.equal(options.action, 'lead');
    assert.equal(options['response-field'], false);
    options.callback('first');
    assert.equal(run('turnstileToken'), 'first');
    options['expired-callback']();
    assert.equal(run('turnstileToken'), '');
    const stale = options.callback;
    await run('startTurnstile()');
    stale('old');
    assert.equal(run('turnstileToken'), '');
    options.callback('fresh');
    assert.equal(run('turnstileToken'), 'fresh');
    options['error-callback']();
    assert.equal(run('turnstileToken'), '');
    run('stopTurnstile()');
    assert.equal(removed, 2);
    options.callback('after close');
    assert.equal(run('turnstileToken'), '');
    context.backdrop.hidden = true;
    await run('startTurnstile()');
    assert.equal(renders, 2);
    context.backdrop.hidden = false;
    context.form.dataset.turnstileSiteKey = '';
    await run('startTurnstile()');
    assert.match(run('turnstileMessage.textContent'), /недоступна/);
    assert.equal(run('turnstileToken'), '');
    console.log('OK:', path);
  }
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
