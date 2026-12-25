import { episodeCode, fromResult, isEmpty, serialize } from './extension';

const show = {
	type: 'tv',
	id: 95396,
	title: 'Severance',
	year: 2022,
	posterPath: '/abc.jpg',
	season: null,
	seasonName: '',
	episode: null,
	episodeName: '',
};

describe('isEmpty', () => {
	it('is true for no value', () => {
		expect(isEmpty(null)).toBe(true);
		expect(isEmpty(undefined)).toBe(true);
		expect(isEmpty({})).toBe(true);
	});

	it('is true for an unknown type or a bad id', () => {
		expect(isEmpty({ type: 'person', id: 3 })).toBe(true);
		expect(isEmpty({ type: 'movie', id: 0 })).toBe(true);
		expect(isEmpty({ type: 'movie', id: '12' })).toBe(true);
	});

	it('is false for a picked film or show', () => {
		expect(isEmpty({ type: 'movie', id: 11 })).toBe(false);
		expect(isEmpty(show)).toBe(false);
	});
});

describe('serialize', () => {
	it('sends only type and id for a film', () => {
		expect(
			serialize({
				type: 'movie',
				id: 11,
				title: 'Star Wars',
				year: 1977,
				posterPath: '/x.jpg',
				season: 1,
				episode: 2,
			})
		).toEqual({ type: 'movie', id: 11 });
	});

	it('sends only type and id for a whole show', () => {
		expect(serialize(show)).toEqual({ type: 'tv', id: 95396 });
	});

	it('sends the season, including Specials as 0', () => {
		expect(serialize({ ...show, season: 2 })).toEqual({
			type: 'tv',
			id: 95396,
			season: 2,
		});
		expect(serialize({ ...show, season: 0 })).toEqual({
			type: 'tv',
			id: 95396,
			season: 0,
		});
	});

	it('sends the episode with its season', () => {
		expect(serialize({ ...show, season: 1, episode: 3 })).toEqual({
			type: 'tv',
			id: 95396,
			season: 1,
			episode: 3,
		});
	});

	it('never sends an episode without a season', () => {
		expect(serialize({ ...show, episode: 3 })).toEqual({
			type: 'tv',
			id: 95396,
		});
	});

	it('never sends names or poster paths', () => {
		const sent = serialize({
			...show,
			season: 1,
			episode: 3,
			episodeName: 'In Perpetuity',
		});
		expect(Object.keys(sent).sort()).toEqual([
			'episode',
			'id',
			'season',
			'type',
		]);
	});
});

describe('episodeCode', () => {
	it('is empty without an episode', () => {
		expect(episodeCode(null)).toBe('');
		expect(episodeCode(show)).toBe('');
		expect(episodeCode({ ...show, season: 1 })).toBe('');
	});

	it('formats season and episode', () => {
		expect(episodeCode({ ...show, season: 1, episode: 3 })).toBe('S1 E3');
		expect(episodeCode({ ...show, season: 0, episode: 1 })).toBe('S0 E1');
	});
});

describe('fromResult', () => {
	it('starts a picked result with no season or episode', () => {
		expect(
			fromResult({
				id: 95396,
				type: 'tv',
				title: 'Severance',
				year: 2022,
				poster_path: '/abc.jpg',
			})
		).toEqual(show);
	});
});
