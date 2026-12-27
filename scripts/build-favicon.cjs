// Optional asset-generation helper. Requires sharp (available in the bundled authoring runtime).
const fs = require('node:fs');
const path = require('node:path');
const sharp = require('sharp');

(async () => {
    const directory = path.resolve(__dirname, '../public');
    const source = fs.readFileSync(path.join(directory, 'favicon.svg'));
    const sizes = [16, 32, 48, 64, 256];
    const images = await Promise.all(sizes.map(size => sharp(source, {density: 192}).resize(size, size).png().toBuffer()));
    const header = Buffer.alloc(6 + sizes.length * 16);
    header.writeUInt16LE(1, 2);
    header.writeUInt16LE(sizes.length, 4);
    let offset = header.length;
    sizes.forEach((size, index) => {
        const entry = 6 + index * 16;
        header[entry] = size === 256 ? 0 : size;
        header[entry + 1] = size === 256 ? 0 : size;
        header.writeUInt16LE(1, entry + 4);
        header.writeUInt16LE(32, entry + 6);
        header.writeUInt32LE(images[index].length, entry + 8);
        header.writeUInt32LE(offset, entry + 12);
        offset += images[index].length;
    });
    fs.writeFileSync(path.join(directory, 'favicon.ico'), Buffer.concat([header, ...images]));
    fs.writeFileSync(path.join(directory, 'favicon-32x32.png'), images[1]);
    await sharp(source, {density: 192}).resize(180, 180).png().toFile(path.join(directory, 'apple-touch-icon.png'));
    console.log('Generated rounded GRA favicon: ICO (16–256px), 32px PNG, and 180px touch icon.');
})().catch(error => { console.error(error); process.exitCode = 1; });
