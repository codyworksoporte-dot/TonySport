import {copyFile, mkdir} from 'node:fs/promises';
import {join} from 'node:path';

export async function stageStackcpMockup(exportRoot) {
  const destination = join(exportRoot, 'mockup-web');
  await mkdir(destination, {recursive: true});
  const shared = new URL('../backend/mockup-pruebas/', import.meta.url);
  await copyFile(new URL('../backend/mockup-web/bridge.php', import.meta.url), join(destination, 'bridge.php'));
  await copyFile(new URL('bridge.php', shared), join(destination, 'guard.php'));
  for (const name of ['generate.php', 'finalize.php', 'magic_eraser.php']) {
    await copyFile(new URL(name, shared), join(destination, name));
  }
}
