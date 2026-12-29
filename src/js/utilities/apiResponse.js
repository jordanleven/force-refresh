// Matches `Version_File_Service::ERROR_NOT_UPDATED`.
export const ERROR_STATIC_FILE_NOT_UPDATED = 'static_file_not_updated';

// Matches `Version_File_Service::ERROR_NOT_REMOVED`.
const ERROR_STATIC_FILE_NOT_REMOVED = 'static_file_not_removed';

/**
 * Checks if the server accepted a request.
 * @param     {object}     response    The response, or undefined when the request failed
 * @return    {boolean}                True when the request was accepted
 */
export const isSuccess = (response) => [200, 201, 202].includes(response?.code);

/**
 * Checks if WordPress couldn't update the static file. Saving settings can still have succeeded.
 * @param     {object}     response    The response, or undefined when the request failed
 * @return    {boolean}                True when the static file is the problem
 */
export const isStaticFileError = (response) => response?.data?.code === ERROR_STATIC_FILE_NOT_UPDATED;

/**
 * Checks if WordPress saved the settings, but couldn't remove the static file that is no longer used.
 * @param     {object}     response    The response, or undefined when the request failed
 * @return    {boolean}                True when open pages keep reading the old static file
 */
export const isStaticFileLeftBehind = (response) => response?.data?.code === ERROR_STATIC_FILE_NOT_REMOVED;
