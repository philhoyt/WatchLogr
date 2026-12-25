import { useEffect, useRef, useState } from '@wordpress/element';
import { errorMessage } from './api';

const IDLE = { data: null, loading: false, error: '' };

/**
 * A value that follows `value` after it has stopped changing for `delay` ms.
 *
 * @param {string} value The value to follow.
 * @param {number} delay Milliseconds to wait.
 * @return {string} The debounced value.
 */
export function useDebounced(value, delay) {
	const [debounced, setDebounced] = useState(value);

	useEffect(() => {
		const timer = setTimeout(() => setDebounced(value), delay);
		return () => clearTimeout(timer);
	}, [value, delay]);

	return debounced;
}

/**
 * Load data whenever `key` changes; `null` loads nothing.
 *
 * A request still in flight when the key changes or the component unmounts
 * is aborted, so a slow answer never overwrites a newer one.
 *
 * @param {(signal: AbortSignal) => Promise} load Receives an AbortSignal.
 * @param {?string}                          key  Identifies what is loaded.
 * @return {{data: ?Array, loading: boolean, error: string}} The request state.
 */
export function useRemote(load, key) {
	const [state, setState] = useState(IDLE);
	const loader = useRef(load);
	loader.current = load;

	useEffect(() => {
		if (key === null) {
			setState(IDLE);
			return undefined;
		}

		const controller = new AbortController();
		setState({ data: null, loading: true, error: '' });

		loader
			.current(controller.signal)
			.then((data) => {
				if (!controller.signal.aborted) {
					setState({ data, loading: false, error: '' });
				}
			})
			.catch((error) => {
				if (!controller.signal.aborted) {
					setState({
						data: null,
						loading: false,
						error: errorMessage(error),
					});
				}
			});

		return () => controller.abort();
	}, [key]);

	return state;
}
