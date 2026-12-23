// CSS-only entry: compiles the frontend themes with the type-family markers
// (scss/theme-split.scss). bin/css-split.js cuts the result into
// public/css/frontend-base.css and frontend-{vc,bar,popup,exit-intent}.css and
// removes this entry's own files.
import "./scss/theme-split.scss";
