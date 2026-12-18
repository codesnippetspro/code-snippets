import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { buildReadme } from '../../scripts/utils/readme'

void describe('buildReadme', () => {
	void it('formats the five newest changelog entries in place', () => {
		const readme = 'Before\n\n<!-- CHANGELOG ENTRIES -->\n\nAfter'
		const changelog = `## [5.0.0] (2026-01-03)

### Added
* New feature

## [4.9.0] (2025-12-01)

### Fixed
* First fix

## [4.8.0] (2025-11-01)

### Changed
* Second fix

## [4.7.0] (2025-10-01)

### Added
* Third fix

## [4.6.0] (2025-09-01)

### Fixed
* Fourth fix

## [4.5.0] (2025-08-01)

### Added
* Older entry`

		assert.equal(buildReadme(readme, changelog), `Before

= 5.0.0 (2026-01-03) =

__Added__

* New feature

= 4.9.0 (2025-12-01) =

__Fixed__

* First fix

= 4.8.0 (2025-11-01) =

__Changed__

* Second fix

= 4.7.0 (2025-10-01) =

__Added__

* Third fix

= 4.6.0 (2025-09-01) =

__Fixed__

* Fourth fix

After`)
	})

	void it('normalizes Windows line endings', () => {
		const readme = '<!-- CHANGELOG ENTRIES -->'
		const changelog = '## [1.0.0] (2026-01-03)\r\n\r\n### Added\r\n* New feature'

		assert.equal(buildReadme(readme, changelog), '= 1.0.0 (2026-01-03) =\n\n__Added__\n\n* New feature')
	})

	void it('throws when the readme marker is missing', () => {
		assert.throws(
			() => buildReadme('No marker here', '## [1.0.0] (2026-01-03)'),
			{ message: 'src/readme.txt is missing the changelog marker.' }
		)
	})

	void it('throws when the changelog has no release entries', () => {
		assert.throws(
			() => buildReadme('<!-- CHANGELOG ENTRIES -->', '# Changelog\n\nNo releases yet.'),
			{ message: 'CHANGELOG.md contains no release entries.' }
		)
	})
})
