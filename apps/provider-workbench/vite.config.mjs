import {defineConfig} from 'vite';
const proxy={'/api':{target:'http://127.0.0.1:18761'}};
export default defineConfig({server:{host:'127.0.0.1',proxy},preview:{host:'127.0.0.1',proxy}});
