import {spawnSync} from 'node:child_process'
import fs from 'node:fs'
const files=fs.readdirSync(new URL('../js/',import.meta.url)).filter(file=>file.endsWith('.js'))
for(const file of files){const check=spawnSync(process.execPath,['--check',new URL('../js/'+file,import.meta.url).pathname],{stdio:'inherit'});if(check.status!==0)process.exit(check.status??1)}
await import('./js-smoke.mjs')
await import('./admin-demo-smoke.mjs')
await import('./admin-role-groups-smoke.mjs')
await import('./admin-statuses-smoke.mjs')
await import('./admin-extension-smoke.mjs')
await import('./admin-case-groups-smoke.mjs')
await import('./cases-smoke.mjs')
await import('./localization-smoke.mjs')
await import('./runtime-behavior.mjs')
await import('./bundle-runtime-smoke.mjs')
console.log('flz_dpa JavaScript tests passed')
