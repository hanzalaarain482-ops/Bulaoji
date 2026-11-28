# Rebuilding the CSS (only if you add new Tailwind classes)

The app ships a ready-made `assets/tailwind.css`, so no CDN or build is needed on the server.
If you edit pages and use Tailwind classes that did not exist before, rebuild it on your computer:

    cd tools
    npm i -D tailwindcss@3.4.17
    npx tailwindcss -c tailwind.config.js -i tailwind.input.css -o ../assets/tailwind.css --minify
