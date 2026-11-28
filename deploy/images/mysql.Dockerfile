FROM golang:1.27-alpine@sha256:70bd7ddea8b6cbe5d6943cde279d6b67feb10cc924fb9100d1d8757c1575b280 AS gosu-build
WORKDIR /src
ENV GOTOOLCHAIN=local CGO_ENABLED=0
RUN set -eux; \
    test "$(go env GOVERSION)" = go1.27.4; \
    wget -O /tmp/gosu.tar.gz https://codeload.github.com/tianon/gosu/tar.gz/6456aaa0f3c854d199d0f037f068eb97515b7513; \
    echo '33d7537d588ea49458b9509bcf4554bdf5ceacc66da71e5caa1058ea3b689c3b  /tmp/gosu.tar.gz' | sha256sum -c -; \
    tar -xzf /tmp/gosu.tar.gz --strip-components=1; \
    mkdir /out; \
    go build -mod=readonly -trimpath -buildvcs=false -o /out/gosu .; \
    go version -m /out/gosu; \
    cp LICENSE /out/gosu-LICENSE

FROM mysql:8.4@sha256:8c233bad33d520a7aae1c1e619c3a9775f4a1ba2d463d692fada04ec7f40be00
# Remove the optional administrative shell, not the server or mysql CLI.
RUN set -eux; \
    microdnf remove -y mysql-shell; \
    microdnf clean all; \
    if rpm -q mysql-shell; then exit 1; fi; \
    if command -v mysqlsh; then exit 1; fi; \
    mysqld --version; \
    mysql --version
COPY --from=gosu-build /out/gosu /usr/local/bin/gosu
COPY --from=gosu-build /out/gosu-LICENSE /usr/share/licenses/gosu/LICENSE
RUN set -eux; gosu --version; test "$(gosu mysql id -u)" = "$(id -u mysql)"
