import { mkdir, readFile, writeFile } from 'fs/promises'
import { dirname } from 'path'
import { buildReadme } from './utils/readme'
import { resolve } from './utils/files'

const DEST_DIR = 'bundle/'

const readmePath = 'src/readme.txt'
const changelogPath = 'CHANGELOG.md'
const outFile = resolve(DEST_DIR, 'readme.txt')


export const bundleReadme = async () => {
	const readme = readFile(resolve(readmePath), 'utf8')
	const changelog = readFile(resolve(changelogPath), 'utf8')
	const output = buildReadme(await readme, await changelog)

	await mkdir(dirname(outFile), { recursive: true })
	await writeFile(outFile, output, 'utf8')
	console.info(`Generated ${outFile}`)
}

if (require.main === module) {
	void bundleReadme().then()
}
