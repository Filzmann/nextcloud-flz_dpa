import {spawnSync} from 'node:child_process'
import fs from 'node:fs'
const files=fs.readdirSync(new URL('../js/',import.meta.url)).filter(file=>file.endsWith('.js'))
for(const file of files){const check=spawnSync(process.execPath,['--check',new URL('../js/'+file,import.meta.url).pathname],{stdio:'inherit'});if(check.status!==0)process.exit(check.status??1)}
await import('./js-smoke.mjs')
await import('./admin-demo-smoke.mjs')
await import('./admin-role-groups-smoke.mjs')
await import('./admin-statuses-smoke.mjs')
await import('./admin-case-groups-smoke.mjs')
await import('./cases-smoke.mjs')
// cases-eb-smoke.mjs importiert js/cases.js in einem eigenen Prozess
// (CJS-Cache ignoriert Query-Strings; Partei 'eb' braucht eine frische Modulinstanz).
const ebCheck = spawnSync(process.execPath, [new URL('./cases-eb-smoke.mjs', import.meta.url).pathname], {stdio: 'inherit'})
if (ebCheck.status !== 0) process.exit(ebCheck.status ?? 1)
await import('./localization-smoke.mjs')
await import('./runtime-behavior.mjs')
await import('./bundle-runtime-smoke.mjs')
console.log('flz_dpa JavaScript tests passed')
