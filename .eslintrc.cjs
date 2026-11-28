/* eslint-env node */
module.exports = {
  root: true,
  parser: 'vue-eslint-parser',
  parserOptions: {
    // parser: '@typescript-eslint/parser', // si NO usas TS, pon "espree" o quítalo
    ecmaVersion: 'latest',
    sourceType: 'module'
  },
  env: { es6: true, browser: true, node: true },
  extends: [
    'eslint:recommended',
    'plugin:vue/vue3-recommended',
    'prettier' // SIEMPRE al final para que gane Prettier
  ],
  plugins: ['vue', '@typescript-eslint'],
  rules: {
    // ajusta a tu estilo/estándar
    'vue/multi-word-component-names': 'off'
  }
}
