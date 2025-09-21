/**
 * PostCSS Configuration for Simple Content Analyzer for LLMs
 *
 * @package SimpleContentAnalyzerForLLMs
 */

module.exports = {
  plugins: [
    require('autoprefixer')({
      overrideBrowserslist: [
        '> 1%',
        'last 2 versions',
        'not ie <= 11'
      ]
    }),
    require('cssnano')({
      preset: 'default'
    })
  ]
};