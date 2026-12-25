import { SNIPPET_TYPE_SCOPES } from '../../types/Snippet'
import { isNetworkAdmin } from '../screen'
import type { Snippet, SnippetAuthor, SnippetScope } from '../../types/Snippet'

const TUPLE_SIZE = 2

const defaults: Omit<Snippet, 'tags'> = {
	id: 0,
	name: '',
	code: '',
	desc: '',
	scope: 'global',
	modified: '',
	active: false,
	locked: false,
	public_source: false,
	run_php: false,
	process_shortcodes: false,
	trashed: false,
	network: isNetworkAdmin(),
	shared_network: null,
	priority: 10,
	conditionId: 0,
	code_error: null,
	code_error_trace: null
}

const isAbsInt = (value: unknown): value is number =>
	'number' === typeof value && 0 < value

const parseStringArray = (value: unknown): string[] | undefined =>
	Array.isArray(value) ? value.filter(entry => 'string' === typeof entry) : undefined

const isCodeError = (value: unknown): value is readonly [string, number] =>
	Array.isArray(value) && TUPLE_SIZE === value.length &&
	'string' === typeof value[0] && 'number' === typeof value[1]

const parseSnippetAuthor = (value: unknown): SnippetAuthor | null => {
	if (!value || 'object' !== typeof value) {
		return null
	}

	const author = <Record<string, unknown>>value
	return {
		id: Number(author.id ?? 0),
		displayName: 'string' === typeof author.display_name ? author.display_name : '',
		avatarUrl: 'string' === typeof author.avatar_url ? author.avatar_url : ''
	}
}

export const isValidScope = (scope: unknown): scope is SnippetScope =>
	'string' === typeof scope && Object.values(SNIPPET_TYPE_SCOPES).some(typeScopes =>
		typeScopes.some(typeScope => typeScope === scope))

export const parseSnippetObject = (fields: unknown): Snippet => {
	const result: Snippet = { ...defaults, tags: [], conditions: {} }

	if ('object' !== typeof fields || null === fields) {
		return result
	}

	return {
		...result,
		...'id' in fields && isAbsInt(fields.id) && { id: fields.id },
		...'name' in fields && 'string' === typeof fields.name && { name: fields.name },
		...'desc' in fields && 'string' === typeof fields.desc && { desc: fields.desc },
		...'code' in fields && 'string' === typeof fields.code && { code: fields.code },
		...'tags' in fields && { tags: parseStringArray(fields.tags) ?? result.tags },
		...'scope' in fields && isValidScope(fields.scope) && { scope: fields.scope },
		...'modified' in fields && 'string' === typeof fields.modified && { modified: fields.modified },
		...'active' in fields && 'boolean' === typeof fields.active && { active: fields.active },
		...'locked' in fields && 'boolean' === typeof fields.locked && { locked: fields.locked },
		...'public_source' in fields && 'boolean' === typeof fields.public_source && { public_source: fields.public_source },
		...'run_php' in fields && 'boolean' === typeof fields.run_php && { run_php: fields.run_php },
		...'process_shortcodes' in fields && 'boolean' === typeof fields.process_shortcodes &&
		{ process_shortcodes: fields.process_shortcodes },
		...'trashed' in fields && 'boolean' === typeof fields.trashed && { trashed: fields.trashed },
		...'network' in fields && 'boolean' === typeof fields.network && { network: fields.network },
		...'shared_network' in fields && 'boolean' === typeof fields.shared_network && { shared_network: fields.shared_network },
		...'priority' in fields && 'number' === typeof fields.priority && { priority: fields.priority },
		...'conditionId' in fields && isAbsInt(fields.conditionId) && { conditionId: fields.conditionId },
		...'condition_id' in fields && isAbsInt(fields.condition_id) && { conditionId: fields.condition_id },
		...'code_error' in fields && isCodeError(fields.code_error) && { code_error: fields.code_error },
		...'code_error_trace' in fields &&
		('string' === typeof fields.code_error_trace || null === fields.code_error_trace) && { code_error_trace: fields.code_error_trace },
		...'last_active' in fields && { lastActive: Number(fields.last_active) },
		...'created_by' in fields && { createdBy: parseSnippetAuthor(fields.created_by) },
		...'updated_by' in fields && { updatedBy: parseSnippetAuthor(fields.updated_by) },
	}
}
