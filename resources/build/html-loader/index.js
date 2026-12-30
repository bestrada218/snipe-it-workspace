// Laravel Mix looks for html-loader even when no .html file is imported. The real package
// needs html-minifier-terser, which has known vulnerabilities and no fixed version.
module.exports = function () {
    throw new Error('Importing .html files is not supported: html-loader is replaced in resources/build/html-loader.');
};
