const webpack = require('webpack');
const path = require("path");
const defaultConfig = require("@wordpress/scripts/config/webpack.config");
const { CleanWebpackPlugin } = require("clean-webpack-plugin");
const MiniCSSExtractPlugin = require("mini-css-extract-plugin");
const DependencyExtractionWebpackPlugin = require( '@wordpress/dependency-extraction-webpack-plugin' );

const isProduction = process.env.NODE_ENV === "production";

const plugins = defaultConfig.plugins.filter(
    (plugin) =>
        plugin.constructor.name != "MiniCssExtractPlugin" &&
        // plugin.constructor.name != "DependencyExtractionWebpackPlugin" &&
        plugin.constructor.name != "CleanWebpackPlugin"
);

const config = {
    ...defaultConfig,
    entry: {
        frontend: path.resolve(
            __dirname,
            "nxdev/notificationx/frontend/index.tsx",
        ),
        crossSite: path.resolve(
            __dirname,
            "nxdev/notificationx/frontend/crossSite.tsx"
        ),
        "gdpr-modal": path.resolve(
            __dirname,
            "nxdev/notificationx/frontend/gdpr-modal.ts"
        ),
    },
    module: {
        ...defaultConfig.module,
        rules: [
            ...defaultConfig.module.rules,
            {
                test: /\.tsx?$/,
                use: "ts-loader",
                exclude: /node_modules/,
            },
            // {
            //     test: /\.(jpg|png|svg)$/,
            //     use: "url-loader",
            //     // type: "asset/source",
            //     dependency: { not: ['url'] },
            // },
            // {
            //     test: /\.(gif)$/,
            //     // use: "url-loader",
			// 	type: 'asset/resource',
            // },
        ],
    },
    resolve: {
        ...defaultConfig.resolve,
        extensions: [".tsx", ".ts", ".js", ".jsx"],
    },
    externals: {
        // Exclude all lodash variants from frontend bundle
        'lodash': 'window._',
        'lodash-es': 'window._',
        'lodash/debounce': 'window._.debounce',
        'lodash/mapValues': 'window._.mapValues',
        // Completely exclude packages not needed in frontend
        'quickbuilder': false
    },
    output: {
        ...defaultConfig.output,
        filename: "public/js/[name].js",
        path: path.resolve(process.cwd(), isProduction ? "assets" : "nxbuild"),
        chunkFilename: (pathData) => {
            const name = pathData.chunk.name || pathData.chunk.id;
            // A type's component (core/renderers.tsx): the hash is there so a
            // browser never pairs a cached file with a newer frontend.js.
            const version = /^js\/frontend-/.test(name) ? "?ver=[contenthash:8]" : "";
            return `public/${name}.js${version}`;
        },
    },
    plugins: [
        new CleanWebpackPlugin({
            // dry: true,
            cleanOnceBeforeBuildPatterns: [
                "public/css/frontend.css",
                "public/css/frontend.css.map",
                "public/js/frontend.js",
                "public/js/frontend.js.map",
                "public/js/frontend-*.js",
                "public/js/frontend-*.js.map",
                "public/css/crossSite.css",
                "public/css/crossSite.css.map",
                "public/js/crossSite.js",
                "public/js/crossSite.js.map",
                "public/css/gdpr-modal.css",
                "public/css/gdpr-modal.css.map",
                "public/js/gdpr-modal.js",
                "public/js/gdpr-modal.js.map",
            ],
        }),
        new MiniCSSExtractPlugin({
            filename: ({ chunk }) => {
                // if (!isProduction) {
                //     return `${chunk.name}.css`;
                // }
                return chunk.name == "admin"
                    ? `admin/css/${chunk.name}.css`
                    : `public/css/${chunk.name}.css`;
            },
        }),
        // new DependencyExtractionWebpackPlugin( {
        //     injectPolyfill: true,
        //     requestToExternal( request ) {
        //         if(request == '@wordpress/dom-ready') //
        //             return false;
        //         return undefined;
        //     },
        // } ),
        new webpack.IgnorePlugin({
            resourceRegExp: /^\.\/locale$/,
            contextRegExp: /moment$/,
        }),
        ...plugins,
    ],
    optimization: {
        ...defaultConfig.optimization,
        splitChunks: {
            ...defaultConfig.optimization.splitChunks,
            // chunks(chunk) {
            //   // exclude `my-excluded-chunk`
            //   console.log(chunk.name);
            //   return chunk.name?.includes('locale/');
            // },
            cacheGroups: {
                ...defaultConfig.optimization.splitChunks.cacheGroups,
                // One file per type, packages included.
                defaultVendors: false,
                // vendors: false,
                // moment: {
                //     test: /node_modules\/moment\/moment.js/,
                //     chunks: 'all',
                //     enforce: false,
                //     name: "js/moment",
                // },
                locale: {
                    test: /node_modules\/moment\/locale\/.*/,
                    chunks: 'all',
                    enforce: true,
                    name(module, chunks, cacheGroupKey) {
                      const moduleFileName = module
                        .identifier()
                        .split('/')
                        .reduceRight((item) => item);
                        // console.log(moduleFileName);
                    //   console.log('name', module.identifier());
                      return 'locale/' + moduleFileName.replace('.js', '');
                    },
                },
            },
        },
    },
};

module.exports = config;
