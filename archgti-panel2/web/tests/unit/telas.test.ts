import { describe, expect, it } from 'vitest';
import { relative, safePath } from '../../src/screens/telas';

describe('caminhos das telas', () => {
  it('aceita só a própria administração', () => {
    expect(relative('http://loja.test/wp-admin/admin.php?page=elementor')).toBe('admin.php?page=elementor');
    expect(safePath('admin.php?page=wc-admin&path=/analytics/overview')).toBe('admin.php?page=wc-admin&path=/analytics/overview');
    for (const bad of ['https://mal.test/x.php', '//mal.test', '../wp-login.php', 'javascript:alert(1)', 'plugin-editor.php']) expect(safePath(bad)).toBe('');
  });
});
