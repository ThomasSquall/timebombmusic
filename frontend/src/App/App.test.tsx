import { ucfirst } from '../utils/string-utils';

// Smoke test that does not need the backend. Rendering <App /> would require
// mocking auth, routing and websockets, so keep this to a pure helper.
describe('smoke', () => {
  it('ucfirst capitalizes every word', () => {
    expect(ucfirst('timebomb music')).toBe('Timebomb Music');
  });
});
