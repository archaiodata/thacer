import js from '@eslint/js'
import skipFormatting from '@vue/eslint-config-prettier/skip-formatting'
import pluginVue from 'eslint-plugin-vue'
import { defineConfig, globalIgnores } from 'eslint/config'
import globals from 'globals'

export default defineConfig([
  globalIgnores(['dist', 'coverage']),

  js.configs.recommended,
  pluginVue.configs['flat/recommended'],
  skipFormatting,

  {
    files: ['src/**/*.{js,vue}'],
    languageOptions: { globals: globals.browser }
  },
  {
    files: ['*.{js,cjs,mjs}'],
    languageOptions: { globals: globals.node }
  },

  {
    rules: {
      // general eslint (and not vue specific) rules :
      curly: 'error'
    }
  },
  {
    files: ['**/*.vue'],
    rules: {
      // Reverse default :
      'vue/attribute-hyphenation': ['error', 'never'],
      // Already in "recommended" or "strongly recommended", but added here to raise error instead of warning :
      'vue/attributes-order': ['error'],
      'vue/block-order': ['error', { order: ['template', 'script', 'style'] }],
      'vue/order-in-components': ['error'],
      'vue/v-bind-style': ['error'],
      'vue/v-on-style': ['error'],
      'vue/require-default-prop': ['error'],
      'vue/component-definition-name-casing': ['error'],
      // Extra vue rules ("uncategorized", or "extension rules") :
      'vue/no-static-inline-styles': ['error'],
      'vue/component-options-name-casing': ['error'],
      'vue/component-name-in-template-casing': ['error']
    }
  }
])
