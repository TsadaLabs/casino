# Third-party notices and release inventory

[AGPL-3.0-only](LICENSE) covers original project software to the extent the project can license it. A package's presence in a lockfile or a container does not transfer its copyright. A commercial agreement covers only the rights its licensor holds. Retain upstream copyright, permission, attribution and NOTICE files with copies that require them.

## Source and package inventory

| Material | Evidence and obligations to check |
| --- | --- |
| Go runtime and operator | Review the [Go module](apps/api-go/go.mod), [checksums](apps/api-go/go.sum) and the licences of transitive dependencies in each binary. |
| Tsada RGS adapter | [httpsign v0.5.2](https://github.com/yaronf/httpsign/tree/v0.5.2) implements HTTP Message Signatures under Apache-2.0. Include the upstream licence and applicable notices with distributions. The signing profile follows [Tsada RGS](https://github.com/TsadaLabs/rgs/tree/main/internal/signing). |
| Player and admin applications | Vue, Vue Router, Pusher JS, Tailwind, the admin's Nuxt and the player's Vite, Tabler Icons for Vue, ofetch and QRCode dependencies report MIT terms in their npm locks. Include required notices for browser bundles as well as server distributions. Check the [player lock](apps/frontend/package-lock.json), [admin npm lock](apps/admin/package-lock.json) and [admin pnpm lock](apps/admin/pnpm-lock.yaml) against the actual build. |
| Provider media and identifiers | Provider-supplied game images, catalog data, brand marks and logos are subject to the applicable supply agreements. Check those agreements before redistributing provider material. The bundled project banners, rank badges and site favicons are documented in the [ownership statement](COPYRIGHT.md). |
| [Admin provider icons](apps/admin/public/providers) | Marks identify [Slotegrator](https://slotegrator.pro/), [GamingDBX](https://gamingdbx.com/), [CPAY](https://cpay.world/), [Resend](https://resend.com/brand), [Google Tag Manager](https://www.gstatic.com/analytics-suite/header/suite/v2/ic_tag_manager.svg), Google and Facebook. The last two reuse the player sign-in artwork. The beaker, puzzle piece and chevron are recolored [Heroicons](https://github.com/tailwindlabs/heroicons) by Tailwind Labs, Inc. under the MIT notice below. |
| Community policy | The [code of conduct](CODE_OF_CONDUCT.md) credits Contributor Covenant and identifies the licence for that adaptation. |

## Distribution-specific questions

- The npm locks include permissive licences, `caniuse-lite` data under CC-BY-4.0 and `node-forge` under BSD-3-Clause OR GPL-2.0. Provide attribution for distributed data and document the selected licence for dual-licensed code. Admin's `lightningcss` packages report MPL-2.0. Check whether covered files or binaries actually ship and meet file-level source and notice obligations in any binary or commercial distribution.
- Lock entries without a licence field include `copy-paste`, `only` and `xmlhttprequest-ssl`. Their installed READMEs or LICENSE identify MIT terms. Collect the notices from the **exact versions distributed**.
- The container stack pulls Go, Node, nginx, Alpine packages, Redis and a PostgreSQL test image. Image and OS package notices need their own inventory. In particular `redis:7-alpine` is a moving tag. Upstream lists BSD-3-Clause through Redis 7.2 and RSALv2 or SSPLv1 for Redis 7.4. Identify the actual digest and terms before redistribution or hosted offerings. The Redis service is a separate process. Its terms are outside the project's AGPL and commercial grants. [Redis licence table](https://redis.io/legal/licenses/)
- For each source archive, built frontend and container image, use the actual resolved inputs to assemble the required licence texts, attributions, source offers and NOTICE files. Record the version, source, rights holder, licence choice and artifact containing each component. This source-tree inventory leaves artifact-specific obligations for release review. [Ownership and succession](COPYRIGHT.md)

## Bundled MIT material

The following notices accompany historical Laravel material, Tailwind CSS, Heroicons and Tabler Icons. Other packages retain their own notices.

### Laravel

```text
The MIT License (MIT)

Copyright (c) Taylor Otwell

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

### Tailwind CSS, Heroicons and Tabler Icons

```text
MIT License

Copyright (c) Tailwind Labs, Inc.
Copyright (c) 2020-2026 Paweł Kuna (Tabler Icons)

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```
