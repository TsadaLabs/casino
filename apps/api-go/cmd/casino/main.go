// Command casino is the standalone backend. Test adapters have their own binaries.
package main

import (
	"context"
	"log"
	"open-casino/api-go/internal/commands"
	"open-casino/api-go/internal/readapi"
	"open-casino/api-go/internal/routeaudit"
	"open-casino/api-go/internal/runtimeapp"
	"os"
	"os/signal"
	"syscall"
)

func main() {
	if len(os.Args) == 3 && os.Args[1] == "api" && os.Args[2] == "-list-routes" {
		mux := routeaudit.List("standalone")
		readapi.Register(mux, nil, nil)
		commands.Register(mux, nil, nil, commands.Options{})
		return
	}
	if len(os.Args) != 2 {
		log.Fatal("usage: casino api|worker|scheduler|websocket|migrate")
	}
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	if err := runtimeapp.Run(ctx, os.Args[1]); err != nil {
		// Startup errors can contain connection strings. Only expose stage and safe codes.
		log.Fatal(runtimeapp.Diagnostic(err))
	}
}
