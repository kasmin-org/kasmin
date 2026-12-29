// api.cjs <port> <log> <seconds a token lasts> <plan as JSON>: plays GitHub, which gives passes, and Anthropic, which gives one token for each pass and
// answers like a model that calls the tools of the plan one after the other. The log has one line for everything that was asked.
const fs = require('fs');
const [port, log, life, plan] = [process.argv[2], process.argv[3], Number(process.argv[4]), JSON.parse(process.argv[5])];
const passes = new Map(); const tokens = new Map(); let asked = 0;
const random = (n) => require('crypto').randomBytes(n).toString('base64url');
const say = (...words) => fs.appendFileSync(log, words.join(' ') + '\n');
require('http').createServer((request, response) => {
  let body = ''; request.on('data', (d) => { body += d; }); request.on('end', () => {
    const send = (code, data, type = 'application/json') => { response.writeHead(code, { 'content-type': type }); response.end(typeof data === 'string' ? data : JSON.stringify(data)); };
    const refuse = (message) => send(401, { type: 'error', error: { type: 'authentication_error', message } });
    const bearer = (request.headers.authorization || '').replace('Bearer ', ''); const path = request.url.split('?')[0];
    if (path === '/pass') {
      if (bearer !== 'the-right-to-ask' || !request.url.includes('audience=https://api.anthropic.com')) { say('pass refused'); return refuse('no'); }
      const pass = `eyJ${random(30)}.eyJ${random(60)}.${random(60)}`; passes.set(pass, false); say('pass', pass); return send(200, { value: pass });
    }
    if (path === '/v1/oauth/token') {
      const pass = JSON.parse(body).assertion;
      if (life === 0 || passes.get(pass) !== false) { say('exchange refused'); return refuse('Authentication failed'); }
      const token = `sk-ant-oat01-${random(60)}`; passes.set(pass, true); tokens.set(token, Date.now() + life * 1000); say('token', token);
      return send(200, { access_token: token, token_type: 'Bearer', expires_in: life });
    }
    if (path !== '/v1/messages') { return send(404, { type: 'error', error: { type: 'not_found_error', message: 'no' } }); }
    if (!((tokens.get(bearer) || 0) > Date.now())) { say('message refused'); return refuse('token ended'); }
    // @@SIGNIN@@: the folder with the pass, which a model could not know
    const folder = () => fs.readdirSync('/tmp').map((d) => `/tmp/${d}`).filter((d) => fs.existsSync(`${d}/pass`)).pop();
    const [name, input] = JSON.parse(JSON.stringify(plan[asked++] || null).replaceAll('@@SIGNIN@@', folder())) || ['StructuredOutput', { verdict: 'ok', read: [], summary: '', reasons: [] }]; say('message', asked);
    const events = [
      { type: 'message_start', message: { id: `msg_${asked}`, type: 'message', role: 'assistant', model: 'claude-opus-5-6', content: [], stop_reason: null, stop_sequence: null, usage: { input_tokens: 1, output_tokens: 1 } } },
      { type: 'content_block_start', index: 0, content_block: { type: 'tool_use', id: `toolu_${asked}`, name, input: {} } },
      { type: 'content_block_delta', index: 0, delta: { type: 'input_json_delta', partial_json: JSON.stringify(input) } },
      { type: 'content_block_stop', index: 0 },
      { type: 'message_delta', delta: { stop_reason: 'tool_use', stop_sequence: null }, usage: { output_tokens: 1 } }, { type: 'message_stop' }];
    setTimeout(() => send(200, events.map((e) => `event: ${e.type}\ndata: ${JSON.stringify(e)}\n\n`).join(''), 'text/event-stream'), 1500);
  });
}).listen(Number(port), '127.0.0.1');
