FROM golang:1.26-alpine AS build
WORKDIR /src
COPY go.mod go.sum ./
RUN go mod download
COPY internal ./internal
COPY cmd/casino ./cmd/casino
RUN CGO_ENABLED=0 go build -mod=readonly -trimpath -ldflags="-s -w" -o /casino ./cmd/casino

FROM build AS checks
COPY acceptance ./acceptance
RUN CGO_ENABLED=0 go test -mod=readonly -c -o /checks ./acceptance && CGO_ENABLED=0 go test -mod=readonly -c -o /payments ./internal/commands
ENTRYPOINT ["/checks","-test.v"]

FROM alpine:3.23 AS runtime
COPY --from=build /etc/ssl/certs/ca-certificates.crt /etc/ssl/certs/ca-certificates.crt
COPY --from=build /casino /usr/local/bin/casino
USER 65534:65534
ENTRYPOINT ["/usr/local/bin/casino"]
CMD ["api"]
